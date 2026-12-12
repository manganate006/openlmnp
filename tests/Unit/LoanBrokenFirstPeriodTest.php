<?php

use App\Models\Loan;
use App\Models\Property;
use App\Models\User;
use App\Services\LoanService;
use Carbon\Carbon;

/**
 * Issue #31 : 1re échéance à période brisée. Exemple de l'issue : 100 000 € à 3 %,
 * fonds débloqués le 10/03, 1re échéance le 20/04, soit 41 jours. La banque facture
 * 100 000 × 3 % × 41 / 365 = 336,99 € d'intérêts sur cette 1re échéance, quand le tableau
 * théorique en comptait 250 € (taux / 12).
 */
function brokenPeriodProperty(User $user, array $extra = []): Property
{
    return Property::forceCreate(array_merge([
        'user_id' => $user->id,
        'name' => 'Bien à période brisée',
        'address' => '31 rue de l\'Issue',
        'city' => 'Lyon',
        'postal_code' => '69003',
        'type' => 'apartment',
        'total_area' => 40,
        'rented_area' => 40, // quote-part = 1
        'acquisition_date' => '2026-03-10',
        'acquisition_price' => 10000000,
        'notary_fees' => 0,
        'land_percentage' => 0,
        'rental_start_date' => '2026-03-10',
        'rental_type' => 'seasonal',
    ], $extra));
}

function brokenPeriodLoan(Property $property, array $extra = []): Loan
{
    $loan = Loan::create(array_merge([
        'property_id' => $property->id,
        'bank_name' => 'Banque Test',
        'amount' => 10000000,
        'annual_rate' => 3.0,
        'duration_months' => 240,
        'start_date' => '2026-03-10',
        'monthly_payment' => 0,
        'insurance_monthly' => 0,
    ], $extra));

    app(LoanService::class)->generateSchedule($loan);

    return $loan->refresh();
}

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->property = brokenPeriodProperty($this->user);
    $this->service = app(LoanService::class);
});

it('compte les intérêts de la 1re période sur les jours réels (exemple de l\'issue #31)', function () {
    $loan = brokenPeriodLoan($this->property, ['first_payment_date' => '2026-04-20']);
    $first = $loan->payments()->orderBy('month_number')->first();
    $second = $loan->payments()->where('month_number', 2)->first();

    expect($loan->hasBrokenFirstPeriod())->toBeTrue()
        ->and($first->payment_date->toDateString())->toBe('2026-04-20')
        // 10 000 000 × 0,03 × 41 / 365 = 33 698,6 centimes
        ->and((int) $first->interest_amount)->toBe(33699)
        // La part de capital reste celle d'une échéance normale.
        ->and((int) $first->capital_amount)->toBe((int) $loan->monthly_payment - 25000)
        ->and($second->payment_date->toDateString())->toBe('2026-05-20')
        ->and((int) $second->interest_amount)->toBe((int) round((int) $first->remaining_capital * 0.03 / 12));
});

it('place toutes les échéances le jour de la 1re et solde le capital à la dernière', function () {
    $loan = brokenPeriodLoan($this->property, ['first_payment_date' => '2026-04-20']);
    $payments = $loan->payments()->orderBy('month_number')->get();

    expect($payments)->toHaveCount(240)
        ->and($payments->every(fn ($p) => $p->payment_date->day === 20))->toBeTrue()
        ->and($payments->last()->payment_date->toDateString())->toBe('2046-03-20')
        ->and((int) $payments->last()->remaining_capital)->toBe(0)
        ->and((int) $payments->sum('capital_amount'))->toBe(10000000)
        ->and($loan->end_date->toDateString())->toBe('2046-03-20');
});

it('ne change rien à un emprunt sans date de 1re échéance', function () {
    $loan = brokenPeriodLoan($this->property);
    $payments = $loan->payments()->orderBy('month_number')->get();

    expect($loan->hasBrokenFirstPeriod())->toBeFalse()
        ->and($payments->first()->payment_date->toDateString())->toBe('2026-04-10')
        ->and((int) $payments->first()->interest_amount)->toBe(25000)
        ->and($payments->last()->payment_date->toDateString())->toBe('2046-03-10')
        ->and($loan->end_date->toDateString())->toBe('2046-03-10');
});

it('rend le même tableau quand la 1re échéance tombe exactement un mois après le déblocage', function () {
    $without = brokenPeriodLoan($this->property);
    $with = brokenPeriodLoan($this->property, ['first_payment_date' => '2026-04-10']);

    $rows = fn (Loan $loan) => $loan->payments()->orderBy('month_number')->get()
        ->map(fn ($p) => [$p->payment_date->toDateString(), $p->capital_amount, $p->interest_amount, $p->remaining_capital])
        ->all();

    expect($with->hasBrokenFirstPeriod())->toBeFalse()
        ->and($rows($with))->toBe($rows($without));
});

it('compte moins d\'intérêts quand la 1re période est plus courte qu\'un mois', function () {
    // Déblocage le 10/03, 1re échéance le 01/04 : 22 jours.
    $loan = brokenPeriodLoan($this->property, ['first_payment_date' => '2026-04-01']);

    expect((int) $loan->payments()->where('month_number', 1)->value('interest_amount'))
        ->toBe((int) round(10000000 * 0.03 * 22 / 365));
});

it('augmente les intérêts déductibles de la 1re année du supplément de la période brisée', function () {
    $without = brokenPeriodLoan($this->property);
    $with = brokenPeriodLoan($this->property, ['first_payment_date' => '2026-04-20']);

    $sans = $this->service->financialChargesForYear($without, 2026)['interest'];
    $avec = $this->service->financialChargesForYear($with, 2026)['interest'];

    // 336,99 € au lieu de 250 € sur la 1re échéance, le reste du tableau étant identique.
    expect(bcsub($avec, $sans, 0))->toBe('8699')
        ->and($this->service->financialChargesForYear($with, 2027))
        ->toEqual($this->service->financialChargesForYear($without, 2027));
});

it('fait partir la 1re période du déblocage pour le prorata d\'un bien habité avant la location (#27)', function () {
    // Mise en location le 31/03 : 20 jours loués sur les 41 de la 1re période.
    $property = brokenPeriodProperty($this->user, [
        'rental_start_date' => '2026-03-31',
        'private_use_before_rental' => true,
    ]);
    $loan = brokenPeriodLoan($property, ['first_payment_date' => '2026-04-20']);

    $rows = $this->service->deductiblePaymentsForYear($loan, 2026);

    expect($rows[0]['payment']->month_number)->toBe(1)
        // 33 699 × 20 / 41, tronqué comme les autres prorata.
        ->and($rows[0]['interest'])->toBe('16438');
});

it('garde actif jusqu\'à sa dernière échéance un emprunt dont la 1re échéance est décalée', function () {
    $start = Carbon::today()->subMonths(12)->subDays(5);

    $plain = brokenPeriodLoan($this->property, [
        'start_date' => $start->toDateString(),
        'duration_months' => 12,
    ]);
    $shifted = brokenPeriodLoan($this->property, [
        'start_date' => $start->toDateString(),
        'first_payment_date' => $start->copy()->addMonths(2)->toDateString(),
        'duration_months' => 12,
    ]);

    $active = Loan::query()->active()->pluck('id')->all();

    expect($plain->end_date->isPast())->toBeTrue()
        ->and($shifted->end_date->isFuture())->toBeTrue()
        ->and($active)->not->toContain($plain->id)
        ->and($active)->toContain($shifted->id);
});

it('refuse une 1re échéance avant le déblocage ou plus d\'un an après', function () {
    expect(Loan::firstPaymentDateError('2026-03-10', '2026-03-10'))->not->toBeNull()
        ->and(Loan::firstPaymentDateError('2026-03-10', '2026-02-20'))->not->toBeNull()
        ->and(Loan::firstPaymentDateError('2026-03-10', '2027-03-11'))->not->toBeNull()
        ->and(Loan::firstPaymentDateError('2026-03-10', '2026-04-20'))->toBeNull()
        ->and(Loan::firstPaymentDateError('2026-03-10', null))->toBeNull();
});

it('calcule le tableau sans rien écrire en base', function () {
    $loan = brokenPeriodLoan($this->property, ['first_payment_date' => '2026-04-20']);
    $stored = $loan->payments()->orderBy('month_number')->get()
        ->map(fn ($p) => [$p->payment_date->toDateString(), $p->interest_amount])->all();

    $loan->payments()->delete();
    $rows = $this->service->computeScheduleRows($loan);

    expect($loan->payments()->count())->toBe(0)
        ->and(array_map(fn ($r) => [$r['payment_date'], $r['interest_amount']], $rows))->toBe($stored);
});
