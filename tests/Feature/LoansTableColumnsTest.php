<?php

use App\Filament\Resources\Loans\Pages\ListLoans;
use App\Models\Loan;
use App\Models\LoanInsurancePeriod;
use App\Models\Property;
use App\Models\User;
use App\Services\LoanService;
use Livewire\Livewire;

/**
 * Colonnes « Assurance » et « Frais d'emprunt » de la liste des emprunts (OP 2872) —
 * absentes jusqu'ici, alors que `GetLoan`/`ListLoans` (MCP) les exposaient déjà.
 */
beforeEach(function () {
    $this->user = User::factory()->create();
    $this->actingAs($this->user);

    $this->property = Property::forceCreate([
        'user_id' => $this->user->id,
        'name' => 'Studio Table',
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

it('shows the fees and the current fixed insurance in the loans list', function () {
    $loan = Loan::create([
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
        'fees_amount' => 85_000,
        'fees_paid_on' => '2021-01-01',
    ]);

    Livewire::test(ListLoans::class)
        ->assertTableColumnStateSet('fees_amount', 85_000, $loan)
        ->assertTableColumnStateSet('insurance', '30,00 €/mois', $loan);
});

it('shows a variable insurance rate instead of an amount', function () {
    $loan = Loan::create([
        'property_id' => $this->property->id,
        'bank_name' => 'Banque Test',
        'amount' => 10_000_000,
        'annual_rate' => 1.500,
        'duration_months' => 60,
        'start_date' => '2021-01-01',
        'monthly_payment' => 0,
        'insurance_monthly' => 0,
        'insurance_type' => 'variable',
        'insurance_rate' => 0.36,
    ]);

    Livewire::test(ListLoans::class)
        ->assertTableColumnStateSet('insurance', '0.36 %/an', $loan);
});

it('shows the delegated insurance once it has taken effect, not the initial one', function () {
    $loan = Loan::create([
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
    app(LoanService::class)->generateSchedule($loan);

    LoanInsurancePeriod::create([
        'loan_id' => $loan->id,
        'effective_date' => now()->subMonth()->toDateString(),
        'insurance_type' => 'fixed',
        'insurance_monthly' => 1500,
        'insurance_rate' => 0,
    ]);

    Livewire::test(ListLoans::class)
        ->assertTableColumnStateSet('insurance', '15,00 €/mois', $loan);
});

it('shows a dash when no fees were paid', function () {
    $loan = Loan::create([
        'property_id' => $this->property->id,
        'bank_name' => 'Banque Test',
        'amount' => 10_000_000,
        'annual_rate' => 1.500,
        'duration_months' => 60,
        'start_date' => '2021-01-01',
        'monthly_payment' => 0,
        'insurance_monthly' => 0,
        'insurance_type' => 'fixed',
        'insurance_rate' => 0,
    ]);

    Livewire::test(ListLoans::class)
        ->assertTableColumnFormattedStateSet('fees_amount', '—', $loan);
});
