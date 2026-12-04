<?php

use App\Models\Loan;
use App\Models\LoanInsurancePeriod;
use App\Models\Property;
use App\Models\User;
use App\Services\LoanService;

/**
 * Délégation d'assurance emprunteur EN COURS DE PRÊT (OP 3010, issue GitHub #27) :
 * `loan_insurance_periods` porte les CHANGEMENTS après la mise en place de l'emprunt,
 * dont l'assurance initiale reste sur les colonnes propres de `Loan`.
 */
beforeEach(function () {
    $this->user = User::factory()->create();
    $this->service = new LoanService();

    $this->property = Property::forceCreate([
        'user_id' => $this->user->id,
        'name' => 'Test Assurance',
        'address' => '1 rue Test',
        'city' => 'Paris',
        'postal_code' => '75001',
        'type' => 'apartment',
        'total_area' => 100,
        'rented_area' => 100,
        'acquisition_date' => '2020-01-01',
        'acquisition_price' => 30000000,
        'notary_fees' => 0,
        'land_percentage' => 15,
        'rental_start_date' => '2021-01-01',
        'rental_type' => 'seasonal',
        'is_primary_residence' => false,
    ]);
});

function loanAssurance(Property $property, array $overrides = []): Loan
{
    return Loan::create(array_merge([
        'property_id' => $property->id,
        'bank_name' => 'BNP',
        'amount' => 10_000_000, // 100 000 €
        'annual_rate' => 1.500,
        'duration_months' => 60, // 5 ans
        'start_date' => '2021-01-01',
        'monthly_payment' => 0,
        'insurance_type' => Loan::INSURANCE_FIXED,
        'insurance_monthly' => 3000, // 30 € — assurance INITIALE
        'insurance_rate' => 0,
    ], $overrides));
}

it('keeps the initial insurance on every payment when no delegation was ever saved', function () {
    $loan = loanAssurance($this->property);

    $this->service->generateSchedule($loan);

    expect($loan->payments()->distinct()->pluck('insurance_amount')->all())->toBe([3000]);
});

it('switches to the delegated insurance from its effective date onward', function () {
    $loan = loanAssurance($this->property);

    LoanInsurancePeriod::create([
        'loan_id' => $loan->id,
        'effective_date' => '2023-01-01',
        'insurance_type' => Loan::INSURANCE_FIXED,
        'insurance_monthly' => 1500, // délégation moins chère : 15 €
        'insurance_rate' => 0,
    ]);

    $this->service->generateSchedule($loan);

    // Échéances de 2021 et 2022 : toujours l'assurance initiale (30 €).
    $before = $loan->payments()->whereYear('payment_date', 2022)->get();
    expect($before)->not->toBeEmpty();
    foreach ($before as $payment) {
        expect($payment->insurance_amount)->toBe(3000);
    }

    // À partir du 1er janvier 2023 (date d'effet) : la nouvelle assurance (15 €).
    $after = $loan->payments()->whereYear('payment_date', '>=', 2023)->get();
    expect($after)->not->toBeEmpty();
    foreach ($after as $payment) {
        expect($payment->insurance_amount)->toBe(1500);
    }
});

it('applies several successive delegations in chronological order', function () {
    $loan = loanAssurance($this->property, ['duration_months' => 60]);

    // Deux délégations saisies dans le désordre : la ligne du temps doit se reconstituer
    // par DATE, pas par ordre de saisie.
    LoanInsurancePeriod::create([
        'loan_id' => $loan->id,
        'effective_date' => '2024-01-01',
        'insurance_type' => Loan::INSURANCE_FIXED,
        'insurance_monthly' => 1000,
        'insurance_rate' => 0,
    ]);
    LoanInsurancePeriod::create([
        'loan_id' => $loan->id,
        'effective_date' => '2022-06-01',
        'insurance_type' => Loan::INSURANCE_FIXED,
        'insurance_monthly' => 2000,
        'insurance_rate' => 0,
    ]);

    $this->service->generateSchedule($loan);

    // ⚠️ `whereDate()`, pas `where()` : le cast `date` persiste en `Y-m-d H:i:s`
    // (piège documenté dans app/CLAUDE.md), un `where('payment_date', '2021-06-01')`
    // ne remonterait jamais rien.
    expect($loan->payments()->whereDate('payment_date', '2021-06-01')->first()->insurance_amount)->toBe(3000)
        ->and($loan->payments()->whereDate('payment_date', '2022-06-01')->first()->insurance_amount)->toBe(2000)
        ->and($loan->payments()->whereDate('payment_date', '2023-12-01')->first()->insurance_amount)->toBe(2000)
        ->and($loan->payments()->whereDate('payment_date', '2024-01-01')->first()->insurance_amount)->toBe(1000)
        ->and($loan->payments()->whereDate('payment_date', '2025-06-01')->first()->insurance_amount)->toBe(1000);
});

it('switches to a variable-rate delegation computed on the remaining capital at that date', function () {
    $loan = loanAssurance($this->property, ['duration_months' => 24]);

    LoanInsurancePeriod::create([
        'loan_id' => $loan->id,
        'effective_date' => '2022-01-01',
        'insurance_type' => Loan::INSURANCE_VARIABLE,
        'insurance_monthly' => 0,
        'insurance_rate' => 1.2, // 1,2 %/an sur le capital restant dû
    ]);

    $this->service->generateSchedule($loan);

    $paymentBefore = $loan->payments()->whereDate('payment_date', '2021-12-01')->first();
    expect($paymentBefore->insurance_amount)->toBe(3000); // assurance initiale, fixe

    // L'assurance de l'échéance du changement se calcule sur le capital restant dû
    // AVANT cette échéance, c'est-à-dire celui laissé par la précédente.
    $paymentAtSwitch = $loan->payments()->whereDate('payment_date', '2022-01-01')->first();
    $expected = (int) round($paymentBefore->remaining_capital * (1.2 / 100 / 12));
    expect($paymentAtSwitch->insurance_amount)->toBe($expected)
        ->and($paymentAtSwitch->insurance_amount)->not->toBe(3000);
});

it('never overwrites an imported schedule, delegation or not', function () {
    $loan = loanAssurance($this->property);
    $this->service->generateSchedule($loan);
    $loan->forceFill(['schedule_source' => Loan::SCHEDULE_IMPORTED])->save();

    $before = $loan->payments()->pluck('insurance_amount')->all();

    LoanInsurancePeriod::create([
        'loan_id' => $loan->id,
        'effective_date' => '2023-01-01',
        'insurance_type' => Loan::INSURANCE_FIXED,
        'insurance_monthly' => 999,
        'insurance_rate' => 0,
    ]);

    $applied = $this->service->generateSchedule($loan);

    expect($applied)->toBeFalse();
    expect($loan->payments()->pluck('insurance_amount')->all())->toBe($before);
});

// --- `Loan::currentInsurance()` : repère affiché (colonne de la liste des emprunts) ---

it('reports the initial insurance as current when no delegation has taken effect yet', function () {
    $loan = loanAssurance($this->property);

    $current = $loan->currentInsurance();

    expect($current['type'])->toBe(Loan::INSURANCE_FIXED)
        ->and($current['monthly'])->toBe(3000)
        ->and($current['effective_date'])->toBeNull();
});

it('reports the delegated insurance as current once its effective date has passed', function () {
    $loan = loanAssurance($this->property);

    LoanInsurancePeriod::create([
        'loan_id' => $loan->id,
        'effective_date' => now()->subYear()->toDateString(),
        'insurance_type' => Loan::INSURANCE_FIXED,
        'insurance_monthly' => 1800,
        'insurance_rate' => 0,
    ]);
    LoanInsurancePeriod::create([
        'loan_id' => $loan->id,
        'effective_date' => now()->addYear()->toDateString(), // pas encore en vigueur
        'insurance_type' => Loan::INSURANCE_FIXED,
        'insurance_monthly' => 999,
        'insurance_rate' => 0,
    ]);

    $current = $loan->currentInsurance();

    expect($current['monthly'])->toBe(1800);
});
