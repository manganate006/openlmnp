<?php

use App\Filament\Resources\Furniture\Pages\CreateFurniture;
use App\Models\Furniture;
use App\Models\Property;
use App\Models\User;
use Livewire\Livewire;

/**
 * Ticket #30196 : un lave-linge de 200 € saisi avec une durée de 0 an (achat à passer en
 * charge) faisait une erreur 500, la dotation restant NULL dans une colonne NOT NULL.
 */
beforeEach(function () {
    $this->user = User::factory()->create();
    $this->actingAs($this->user);
    $this->property = Property::create([
        'user_id' => $this->user->id, 'name' => 'Studio', 'address' => '1 rue du Test',
        'city' => 'Lyon', 'postal_code' => '69003', 'type' => 'apartment',
        'total_area' => 45, 'rented_area' => 45, 'acquisition_date' => '2026-05-26',
        'acquisition_price' => 20000000, 'land_percentage' => 15,
        'rental_start_date' => '2026-06-01', 'rental_type' => 'seasonal',
        'is_primary_residence' => false,
    ]);
});

it('refuse une durée de 0 an dans le formulaire et renvoie vers Dépenses', function () {
    Livewire::test(CreateFurniture::class)
        ->fillForm([
            'property_id' => $this->property->id,
            'description' => 'Lave linge',
            'amount' => 200,
            'purchase_date' => '2026-07-07',
            'duration_years' => 0,
        ])
        ->call('create')
        ->assertHasFormErrors(['duration_years' => 'min']);

    expect(Furniture::count())->toBe(0);
});

it('enregistre une dotation nulle plutôt que de lever une erreur SQL sans durée', function () {
    $furniture = Furniture::create([
        'property_id' => $this->property->id,
        'description' => 'Lave linge',
        'amount' => 20000,
        'purchase_date' => '2026-07-07',
        'duration_years' => 0,
        'is_dedicated' => true,
    ]);

    expect($furniture->fresh()->annual_depreciation)->toBe(0);
});
