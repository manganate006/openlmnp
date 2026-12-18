<?php

use App\Filament\Resources\FiscalYears\Pages\EditFiscalYear;
use App\Filament\Resources\Properties\Pages\EditProperty;
use App\Mcp\Tools\GetFiscalYear;
use App\Mcp\Tools\GetProperty;
use App\Models\FiscalYear;
use App\Models\Furniture;
use App\Models\Property;
use App\Models\PropertyComponent;
use App\Models\User;
use Laravel\Mcp\Request as McpRequest;
use Livewire\Livewire;

/**
 * Issue #33 : affichage du bloc « Amortissements déduits » (exercice fiscal), du bloc
 * « Amortissements à réintégrer à la revente » (bien), et des champs MCP correspondants.
 */
beforeEach(function () {
    $this->user = User::factory()->create();
    $this->actingAs($this->user);
});

function dddProperty(User $user): Property
{
    return Property::forceCreate([
        'user_id' => $user->id,
        'name' => 'Studio Bastille',
        'address' => '1 rue de la Bastille',
        'city' => 'Paris',
        'postal_code' => '75011',
        'type' => 'apartment',
        'total_area' => 30,
        'rented_area' => 30,
        'acquisition_date' => '2015-01-01',
        'acquisition_price' => 20_000_000,
        'notary_fees' => 0,
        'market_value' => null,
        'land_percentage' => 0,
        'rental_start_date' => '2015-01-01',
        'rental_type' => 'seasonal',
        'is_primary_residence' => false,
    ]);
}

it('shows the deducted depreciation block on the fiscal year edit page', function () {
    $property = dddProperty($this->user);

    PropertyComponent::forceCreate([
        'property_id' => $property->id,
        'name' => 'Gros œuvre',
        'percentage' => 100,
        'duration_years' => 50,
        'base_amount' => 10_000_000,
        'annual_depreciation' => 200_000,
        'base_source' => PropertyComponent::BASE_SOURCE_MANUAL,
        'depreciation_start_date' => '2015-01-01',
        'sort_order' => 1,
    ]);

    $fiscalYear = FiscalYear::forceCreate([
        'user_id' => $this->user->id,
        'year' => 2024,
        'status' => FiscalYear::STATUS_DRAFT,
        'total_income' => 0,
        'total_expenses' => 0,
        'total_depreciation' => 200_000,
        'capped_depreciation' => 200_000,
        'deferred_depreciation' => 0,
        'fiscal_result' => 0,
    ]);

    Livewire::test(EditFiscalYear::class, ['record' => $fiscalYear->getRouteKey()])
        ->assertSuccessful()
        ->assertSee('Amortissements déduits')
        ->assertSee('Réintégrable (immeuble, travaux, frais)')
        ->assertSee("2\u{202F}000,00")
        ->assertSee('Estimation selon la convention');
});

it('shows the resale reintegration block on the property edit page', function () {
    $property = dddProperty($this->user);

    PropertyComponent::forceCreate([
        'property_id' => $property->id,
        'name' => 'Gros œuvre',
        'percentage' => 100,
        'duration_years' => 50,
        'base_amount' => 10_000_000,
        'annual_depreciation' => 200_000,
        'base_source' => PropertyComponent::BASE_SOURCE_MANUAL,
        'depreciation_start_date' => '2015-01-01',
        'sort_order' => 1,
    ]);

    Furniture::forceCreate([
        'property_id' => $property->id,
        'description' => 'Canapé',
        'amount' => 500_000,
        'purchase_date' => '2015-01-01',
        'duration_years' => 10,
        'is_dedicated' => true,
        'annual_depreciation' => 50_000,
        'depreciation_source' => Furniture::DEPRECIATION_SOURCE_MANUAL,
    ]);

    FiscalYear::forceCreate([
        'user_id' => $this->user->id,
        'year' => 2024,
        'status' => FiscalYear::STATUS_DRAFT,
        'total_income' => 0,
        'total_expenses' => 0,
        'total_depreciation' => 250_000,
        'capped_depreciation' => 250_000,
        'deferred_depreciation' => 0,
        'fiscal_result' => 0,
    ]);

    Livewire::test(EditProperty::class, ['record' => $property->getRouteKey()])
        ->assertSuccessful()
        ->assertSee('Revente')
        ->assertSee('Amortissements à réintégrer à la revente')
        ->assertSee("2\u{202F}000,00")
        ->assertSee('pas un calcul de plus-value complet');
});

it('exposes the deducted depreciation breakdown through get_fiscal_year', function () {
    $property = dddProperty($this->user);

    PropertyComponent::forceCreate([
        'property_id' => $property->id,
        'name' => 'Gros œuvre',
        'percentage' => 100,
        'duration_years' => 50,
        'base_amount' => 10_000_000,
        'annual_depreciation' => 200_000,
        'base_source' => PropertyComponent::BASE_SOURCE_MANUAL,
        'depreciation_start_date' => '2015-01-01',
        'sort_order' => 1,
    ]);

    $fiscalYear = FiscalYear::forceCreate([
        'user_id' => $this->user->id,
        'year' => 2024,
        'status' => FiscalYear::STATUS_DRAFT,
        'total_income' => 0,
        'total_expenses' => 0,
        'total_depreciation' => 200_000,
        'capped_depreciation' => 200_000,
        'deferred_depreciation' => 0,
        'fiscal_result' => 0,
    ]);

    $response = (new GetFiscalYear)->handle(new McpRequest(['year' => $fiscalYear->year]));
    $data = json_decode((string) $response->content(), true);

    expect($data['deducted_depreciation']['reintegrable_eur'])->toBe('2000.00')
        ->and($data['deducted_depreciation']['furniture_eur'])->toBe('0.00')
        ->and($data['deducted_depreciation']['unallocated_eur'])->toBe('0.00')
        ->and($data['deducted_depreciation']['from_year']['reintegrable_eur'])->toBe('2000.00')
        ->and($data['deducted_depreciation']['from_carryforward']['reintegrable_eur'])->toBe('0.00');
});

it('exposes the cumulative reintegrable depreciation through get_property', function () {
    $property = dddProperty($this->user);

    PropertyComponent::forceCreate([
        'property_id' => $property->id,
        'name' => 'Gros œuvre',
        'percentage' => 100,
        'duration_years' => 50,
        'base_amount' => 10_000_000,
        'annual_depreciation' => 200_000,
        'base_source' => PropertyComponent::BASE_SOURCE_MANUAL,
        'depreciation_start_date' => '2015-01-01',
        'sort_order' => 1,
    ]);

    FiscalYear::forceCreate([
        'user_id' => $this->user->id,
        'year' => 2024,
        'status' => FiscalYear::STATUS_DRAFT,
        'total_income' => 0,
        'total_expenses' => 0,
        'total_depreciation' => 200_000,
        'capped_depreciation' => 200_000,
        'deferred_depreciation' => 0,
        'fiscal_result' => 0,
    ]);

    $response = (new GetProperty)->handle(new McpRequest(['property_id' => $property->id]));
    $data = json_decode((string) $response->content(), true);

    expect($data['reintegrable_depreciation']['cumulative_reintegrable_eur'])->toBe('2000.00')
        ->and($data['reintegrable_depreciation']['by_year_eur'][2024])->toBe('2000.00');
});
