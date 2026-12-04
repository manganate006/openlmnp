<?php

use App\Filament\Pages\LoanDetail;
use App\Models\FiscalYear;
use App\Models\Loan;
use App\Models\LoanInsurancePeriod;
use App\Models\Property;
use App\Models\User;
use App\Services\FiscalYearService;
use App\Services\LoanService;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;

/**
 * Action « Changements d'assurance » (délégation en cours de prêt, OP 3010) sur la fiche
 * de détail de l'emprunt.
 */
beforeEach(function () {
    $this->user = User::factory()->create();
    $this->actingAs($this->user);

    $this->property = Property::forceCreate([
        'user_id' => $this->user->id,
        'name' => 'Studio Délégation',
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

    $this->loan = Loan::create([
        'property_id' => $this->property->id,
        'bank_name' => 'Banque Test',
        'amount' => 10_000_000,
        'annual_rate' => 1.500,
        'duration_months' => 60,
        'start_date' => '2021-01-01',
        'monthly_payment' => 0,
        'insurance_monthly' => 3000,
        'insurance_type' => 'fixed',
        'insurance_rate' => 0,
    ]);

    app(LoanService::class)->generateSchedule($this->loan);
});

it('adds a delegation and regenerates the theoretical schedule from its effective date', function () {
    Livewire::test(LoanDetail::class, ['loanId' => $this->loan->id])
        ->mountAction(TestAction::make('manage_insurance_periods'))
        ->setActionData(['periods' => [
            ['effective_date' => '2023-01-01', 'insurance_type' => 'fixed', 'insurance_monthly' => '15.00', 'insurance_rate' => '0'],
        ]])
        ->callMountedAction()
        ->assertHasNoActionErrors();

    expect(LoanInsurancePeriod::where('loan_id', $this->loan->id)->count())->toBe(1);

    $period = LoanInsurancePeriod::where('loan_id', $this->loan->id)->first();
    expect($period->effective_date->toDateString())->toBe('2023-01-01')
        ->and($period->insurance_monthly)->toBe(1500);

    expect($this->loan->payments()->whereDate('payment_date', '2022-12-01')->first()->insurance_amount)->toBe(3000)
        ->and($this->loan->payments()->whereDate('payment_date', '2023-01-01')->first()->insurance_amount)->toBe(1500);
});

it('reopens the form on the periods already saved', function () {
    LoanInsurancePeriod::create([
        'loan_id' => $this->loan->id,
        'effective_date' => '2022-06-01',
        'insurance_type' => 'fixed',
        'insurance_monthly' => 2000,
        'insurance_rate' => 0,
    ]);

    // Un Repeater réindexe son état par UUID, pas par position : comparer le tableau
    // brut échouerait sur les clés plutôt que sur le contenu (même piège que
    // LinkedDossierCoOwnersDefaultTest), d'où `array_values()` sur l'état lu directement
    // plutôt qu'`assertActionDataSet()`.
    $test = Livewire::test(LoanDetail::class, ['loanId' => $this->loan->id])
        ->mountAction(TestAction::make('manage_insurance_periods'));

    $schemaName = $test->instance()->getMountedActionSchemaName();
    $periodsState = $test->instance()->{$schemaName}
        ->getFlatComponents(withActions: false, withHidden: true)['periods']
        ->getState();

    // L'état lu ici est la représentation ÉDITABLE (euros, avant `dehydrateStateUsing`),
    // pas celle enregistrée en base (centimes) — seule la date ignore l'heure du jour.
    $rows = array_values($periodsState);
    expect($rows)->toHaveCount(1);
    expect(\Carbon\Carbon::parse($rows[0]['effective_date'])->toDateString())->toBe('2022-06-01');
    expect((float) $rows[0]['insurance_monthly'])->toBe(20.0);
    expect($rows[0]['insurance_type'])->toBe('fixed');
});

it('refuses two delegations on the same effective date', function () {
    Livewire::test(LoanDetail::class, ['loanId' => $this->loan->id])
        ->mountAction(TestAction::make('manage_insurance_periods'))
        ->setActionData(['periods' => [
            ['effective_date' => '2023-01-01', 'insurance_type' => 'fixed', 'insurance_monthly' => '15.00', 'insurance_rate' => '0'],
            ['effective_date' => '2023-01-01', 'insurance_type' => 'fixed', 'insurance_monthly' => '20.00', 'insurance_rate' => '0'],
        ]])
        ->callMountedAction()
        ->assertHasActionErrors(['periods']);

    expect(LoanInsurancePeriod::where('loan_id', $this->loan->id)->count())->toBe(0);
});

it('refuses an effective date on or before the loan start date', function () {
    Livewire::test(LoanDetail::class, ['loanId' => $this->loan->id])
        ->mountAction(TestAction::make('manage_insurance_periods'))
        ->setActionData(['periods' => [
            ['effective_date' => '2021-01-01', 'insurance_type' => 'fixed', 'insurance_monthly' => '15.00', 'insurance_rate' => '0'],
        ]])
        ->callMountedAction()
        ->assertHasActionErrors();
});

it('hides the action on a loan with an imported schedule', function () {
    $this->loan->forceFill(['schedule_source' => Loan::SCHEDULE_IMPORTED])->save();

    Livewire::test(LoanDetail::class, ['loanId' => $this->loan->id])
        ->assertActionHidden('manage_insurance_periods');
});

it('recalculates draft fiscal years but never a closed one, after a delegation', function () {
    $open = FiscalYear::forceCreate(['user_id' => $this->user->id, 'year' => 2023, 'status' => FiscalYear::STATUS_DRAFT]);
    $closed = FiscalYear::forceCreate(['user_id' => $this->user->id, 'year' => 2024, 'status' => FiscalYear::STATUS_CLOSED, 'total_expenses' => 123456]);

    Livewire::test(LoanDetail::class, ['loanId' => $this->loan->id])
        ->mountAction(TestAction::make('manage_insurance_periods'))
        ->setActionData(['periods' => [
            ['effective_date' => '2023-06-01', 'insurance_type' => 'fixed', 'insurance_monthly' => '15.00', 'insurance_rate' => '0'],
        ]])
        ->callMountedAction()
        ->assertHasNoActionErrors();

    $expectedOpen = app(FiscalYearService::class)->computeTotals($open->refresh())['total_expenses'];
    expect($open->refresh()->total_expenses)->toBe($expectedOpen);
    // L'exercice clôturé n'est jamais recalculé automatiquement : la valeur de départ,
    // choisie délibérément différente de ce qu'un recalcul produirait, doit survivre.
    expect($closed->refresh()->total_expenses)->toBe(123456);
});

it('clears all delegations and falls back to the initial insurance alone', function () {
    LoanInsurancePeriod::create([
        'loan_id' => $this->loan->id,
        'effective_date' => '2022-06-01',
        'insurance_type' => 'fixed',
        'insurance_monthly' => 2000,
        'insurance_rate' => 0,
    ]);

    Livewire::test(LoanDetail::class, ['loanId' => $this->loan->id])
        ->mountAction(TestAction::make('manage_insurance_periods'))
        ->setActionData(['periods' => []])
        ->callMountedAction()
        ->assertHasNoActionErrors();

    expect(LoanInsurancePeriod::where('loan_id', $this->loan->id)->count())->toBe(0);
    expect($this->loan->payments()->distinct()->pluck('insurance_amount')->all())->toBe([3000]);
});
