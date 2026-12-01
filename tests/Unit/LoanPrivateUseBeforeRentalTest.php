<?php

use App\Models\AccountingEntry;
use App\Models\Loan;
use App\Models\LoanPayment;
use App\Models\Property;
use App\Models\User;
use App\Services\AccountingEntryService;
use App\Services\FiscalYearService;
use App\Services\LoanService;

/**
 * Issue #27 : un bien d'abord occupé en résidence principale, puis loué à partir du
 * 26/08/2026, avec un emprunt qui court depuis janvier 2025. Les intérêts, l'assurance
 * emprunteur et les frais d'emprunt de la période privée ne sont pas des charges de
 * l'activité. La borne ne joue que si la case `private_use_before_rental` est cochée :
 * un bien acheté pour être loué garde ses intérêts intercalaires déductibles.
 *
 * Échéances fixes, posées à la main, le 5 de chaque mois : 200 € d'intérêts et 30 €
 * d'assurance. Celle du 05/09/2026 rémunère la période du 05/08 au 05/09 (31 jours),
 * dont 10 jours loués (du 26/08 au 05/09).
 */
function privateUseProperty(User $user, bool $privateUse): Property
{
    return Property::forceCreate([
        'user_id' => $user->id,
        'name' => 'Ancienne résidence principale',
        'address' => '3 rue du Ticket',
        'city' => 'Nantes',
        'postal_code' => '44000',
        'type' => 'apartment',
        'total_area' => 50,
        'rented_area' => 50, // quote-part = 1
        'acquisition_date' => '2025-01-01',
        'acquisition_price' => 20000000,
        'notary_fees' => 0,
        'land_percentage' => 0,
        'rental_start_date' => '2026-08-26',
        'private_use_before_rental' => $privateUse,
        'rental_type' => 'seasonal',
    ]);
}

function privateUseLoan(Property $property, array $extra = []): Loan
{
    $loan = Loan::create(array_merge([
        'property_id' => $property->id,
        'bank_name' => 'Banque Test',
        'amount' => 10000000,
        'annual_rate' => 2.0,
        'duration_months' => 120,
        'start_date' => '2025-01-05',
        'monthly_payment' => 0,
        'insurance_monthly' => 0,
    ], $extra));

    $loan->payments()->delete();

    for ($month = 1; $month <= 36; $month++) {
        LoanPayment::create([
            'loan_id' => $loan->id,
            'payment_date' => Carbon\Carbon::create(2025, 1, 5)->addMonthsNoOverflow($month - 1)->toDateString(),
            'month_number' => $month,
            'capital_amount' => 50000,
            'interest_amount' => 20000,
            'insurance_amount' => 3000,
            'remaining_capital' => 10000000 - 50000 * $month,
        ]);
    }

    return $loan;
}

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->loanService = app(LoanService::class);
});

it('keeps every payment of the year when the property was not used privately', function () {
    $loan = privateUseLoan(privateUseProperty($this->user, privateUse: false));

    expect($this->loanService->financialChargesForYear($loan, 2025))
        ->toBe(['interest' => '240000', 'insurance' => '36000'])
        ->and($this->loanService->financialChargesForYear($loan, 2026))
        ->toBe(['interest' => '240000', 'insurance' => '36000']);
});

it('drops the private period and prorates the straddling payment in the rental year', function () {
    $loan = privateUseLoan(privateUseProperty($this->user, privateUse: true));

    // 05/09 : 20 000 × 10 / 31 = 6 451 ; 30 € × 10 / 31 = 967. Puis octobre à décembre.
    expect($this->loanService->financialChargesForYear($loan, 2026))
        ->toBe(['interest' => '66451', 'insurance' => '9967']);

    $rows = $this->loanService->deductiblePaymentsForYear($loan, 2026);
    expect(array_map(fn ($row) => $row['payment']->payment_date->format('m-d'), $rows))
        ->toBe(['09-05', '10-05', '11-05', '12-05']);
});

it('deducts nothing before the rental year and everything after it', function () {
    $loan = privateUseLoan(privateUseProperty($this->user, privateUse: true));

    expect($this->loanService->financialChargesForYear($loan, 2025))
        ->toBe(['interest' => '0', 'insurance' => '0'])
        ->and($this->loanService->financialChargesForYear($loan, 2027))
        ->toBe(['interest' => '240000', 'insurance' => '36000']);
});

it('bounds the charges at the first rental, micro-BIC included', function () {
    $property = privateUseProperty($this->user, privateUse: true);
    $property->forceFill(['rental_start_date' => '2027-01-01', 'activity_start_date' => '2026-08-26'])->save();
    $loan = privateUseLoan($property);

    expect($this->loanService->financialChargesForYear($loan, 2026))
        ->toBe(['interest' => '66451', 'insurance' => '9967']);
});

it('feeds the same bounded charges to the fiscal result and to the FEC', function () {
    $loan = privateUseLoan(privateUseProperty($this->user, privateUse: true));

    $fiscalYearService = app(FiscalYearService::class);
    $fiscalYear = $fiscalYearService->getOrCreate($this->user, 2026);

    expect($fiscalYearService->computeTotals($fiscalYear)['total_expenses'])->toBe(66451 + 9967);

    app(AccountingEntryService::class)->generateForFiscalYear($fiscalYear);
    $entries = AccountingEntry::where('fiscal_year_id', $fiscalYear->id)->get();

    expect($entries->where('account_code', '6611')->sum('debit'))->toBe(66451)
        ->and($entries->where('account_code', '616')->sum('debit'))->toBe(9967)
        ->and($loan->getInterestsForYear(2026))->toBe(240000); // le tableau, lui, reste brut
});

it('prorates the spread loan-fee fraction of the rental year and drops the earlier ones', function () {
    $this->user->forceFill(['loan_fees_spread_from' => 2025])->save();
    $loan = privateUseLoan(privateUseProperty($this->user, privateUse: true), [
        'fees_amount' => 120000, // 120 € par an sur 10 ans
        'fees_paid_on' => '2025-01-10',
    ]);

    // 2026 : 12 000 × 128 jours (26/08 → 31/12) / 365. Le reste à étaler ne change pas :
    // la part de la période privée est perdue, pas reportée.
    expect($this->loanService->feesForYear($loan, 2025))
        ->toBe(['deducted' => '0', 'remaining_end' => '108000', 'mode' => 'spread'])
        ->and($this->loanService->feesForYear($loan, 2026))
        ->toBe(['deducted' => '4208', 'remaining_end' => '96000', 'mode' => 'spread'])
        ->and($this->loanService->feesForYear($loan, 2027))
        ->toBe(['deducted' => '12000', 'remaining_end' => '84000', 'mode' => 'spread']);
});

it('deducts loan fees paid immediately only if they were paid after the first rental', function () {
    $before = privateUseLoan(privateUseProperty($this->user, privateUse: true), [
        'fees_amount' => 90000,
        'fees_paid_on' => '2026-03-01',
    ]);
    $after = privateUseLoan(privateUseProperty($this->user, privateUse: true), [
        'fees_amount' => 90000,
        'fees_paid_on' => '2026-09-01',
    ]);

    expect($this->loanService->feesForYear($before, 2026)['deducted'])->toBe('0')
        ->and($this->loanService->feesForYear($after, 2026)['deducted'])->toBe('90000');
});

it('leaves loan fees untouched when the property was not used privately', function () {
    $this->user->forceFill(['loan_fees_spread_from' => 2025])->save();
    $loan = privateUseLoan(privateUseProperty($this->user, privateUse: false), [
        'fees_amount' => 120000,
        'fees_paid_on' => '2025-01-10',
    ]);

    expect($this->loanService->feesForYear($loan, 2025)['deducted'])->toBe('12000')
        ->and($this->loanService->feesForYear($loan, 2026)['deducted'])->toBe('12000');
});
