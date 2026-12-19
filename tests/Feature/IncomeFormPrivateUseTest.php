<?php

use App\Filament\Resources\Incomes\Pages\CreateIncome;
use App\Models\Income;
use App\Models\Property;
use App\Models\User;
use Livewire\Livewire;

/**
 * Formulaire des recettes : sélecteur de nature (OP 3221). En occupation personnelle
 * (avantage en nature), la source/plateforme, la commission et le voyageur n'ont pas lieu
 * d'être saisis — et ne sont de toute façon jamais pris en compte (`Income::booted()`).
 */
beforeEach(function () {
    $this->user = User::factory()->create();
    $this->actingAs($this->user);

    $this->property = Property::create([
        'user_id' => $this->user->id, 'name' => 'Studio', 'address' => '1 rue du Test',
        'city' => 'Lyon', 'postal_code' => '69003', 'type' => 'apartment',
        'total_area' => 45, 'rented_area' => 45, 'acquisition_date' => '2022-01-01',
        'acquisition_price' => 20000000, 'land_percentage' => 15,
        'rental_start_date' => '2022-03-01', 'rental_type' => 'seasonal',
        'is_primary_residence' => false,
    ]);
});

it('creates a private-use income from the form without a source, and forces the neutral fields', function () {
    Livewire::test(CreateIncome::class)
        ->fillForm([
            'property_id' => $this->property->id,
            'nature' => 'private_use',
            'income_date' => '2026-07-10',
            'amount' => '1200.00',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $income = Income::where('property_id', $this->property->id)->firstOrFail();

    expect($income->nature)->toBe(Income::NATURE_PRIVATE_USE)
        ->and($income->amount)->toBe(120_000)
        ->and($income->source)->toBe(Income::SOURCE_OTHER)
        ->and($income->platform_fee)->toBe(0)
        ->and($income->tva_rate)->toBe(0);
});

it('still requires a source for an ordinary rent income', function () {
    Livewire::test(CreateIncome::class)
        ->fillForm([
            'property_id' => $this->property->id,
            'nature' => 'rent',
            'source' => null,
            'income_date' => '2026-07-10',
            'amount' => '1200.00',
        ])
        ->call('create')
        ->assertHasFormErrors(['source']);
});

it('lists the nature of each income', function () {
    Income::create([
        'property_id' => $this->property->id, 'income_date' => '2026-07-10',
        'amount' => 50000, 'nature' => 'private_use', 'source' => 'other',
    ]);

    Livewire::test(\App\Filament\Resources\Incomes\Pages\ListIncomes::class)
        ->assertCanSeeTableRecords(Income::all())
        ->assertSee('Occupation personnelle (avantage en nature)');
});
