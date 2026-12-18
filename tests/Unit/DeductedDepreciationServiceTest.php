<?php

use App\Models\FiscalYear;
use App\Models\Furniture;
use App\Models\Property;
use App\Models\PropertyComponent;
use App\Models\User;
use App\Services\DeductedDepreciationService;

/**
 * Issue #33 : à la revente, seuls les amortissements RÉINTÉGRABLES (immeuble, travaux,
 * frais d'acquisition amortis) viennent majorer la plus-value — jamais ceux du mobilier,
 * ni un amortissement réputé différé resté inutilisé. Ce service reconstitue cette
 * répartition en rejouant la chaîne d'exercices, sans rien recalculer que
 * `FiscalYearService` n'ait déjà stocké.
 *
 * Les composants/meubles sont créés en mode MANUEL (`base_source`/`depreciation_source` =
 * `manual`) pour fixer `annual_depreciation` au centime près, sans dépendre de la durée ou
 * de la base — seule la dotation annuelle compte ici. Démarrage au 1er janvier et durée
 * longue : chaque année de test tombe en pleine annuité, sans prorata de première ni de
 * dernière année.
 */
beforeEach(function () {
    $this->user = User::factory()->create();
    $this->service = app(DeductedDepreciationService::class);
});

function ddsProperty(User $user, string $name = 'Bien'): Property
{
    return Property::forceCreate([
        'user_id' => $user->id,
        'name' => $name,
        'address' => '1 rue Test',
        'city' => 'Paris',
        'postal_code' => '75001',
        'type' => 'apartment',
        'total_area' => 100,
        'rented_area' => 100,
        'acquisition_date' => '2015-01-01',
        'acquisition_price' => 30_000_000,
        'notary_fees' => 0,
        'market_value' => null,
        'land_percentage' => 0,
        'rental_start_date' => '2015-01-01',
        'rental_type' => 'seasonal',
        'is_primary_residence' => false,
    ]);
}

function ddsBuilding(Property $property, int $annualCents, string $name = 'Gros œuvre'): PropertyComponent
{
    return PropertyComponent::forceCreate([
        'property_id' => $property->id,
        'name' => $name,
        'percentage' => 100,
        'duration_years' => 50,
        'base_amount' => $annualCents * 50,
        'annual_depreciation' => $annualCents,
        'base_source' => PropertyComponent::BASE_SOURCE_MANUAL,
        'depreciation_start_date' => '2015-01-01',
        'sort_order' => 1,
    ]);
}

function ddsFurniture(Property $property, int $annualCents): Furniture
{
    // Durée alignée sur celle du composant immeuble (50 ans) : un plan de 10 ans réel
    // se terminerait en 2024 (2015 + 10 - 1) et l'« exercice de rattrapage » de 2025
    // (nominalEnd + 1) n'y reprendrait alors QUE le reliquat de prorata de 2015 — ici nul,
    // le plan ayant démarré un 1er janvier. Les années de test tomberaient donc en pleine
    // annuité pour l'immeuble mais à 0 pour le mobilier, ce qui n'est pas ce que ces tests
    // veulent isoler.
    return Furniture::forceCreate([
        'property_id' => $property->id,
        'description' => 'Meubles',
        'amount' => $annualCents * 50,
        'purchase_date' => '2015-01-01',
        'duration_years' => 50,
        'is_dedicated' => true,
        'annual_depreciation' => $annualCents,
        'depreciation_source' => Furniture::DEPRECIATION_SOURCE_MANUAL,
    ]);
}

function ddsFiscalYear(
    User $user,
    int $year,
    int $total,
    int $capped,
    int $deferred,
    int $previousDeferred = 0,
    string $status = FiscalYear::STATUS_DRAFT,
    int $openingDeferred = 0,
    ?string $openingSource = null,
): FiscalYear {
    return FiscalYear::forceCreate([
        'user_id' => $user->id,
        'year' => $year,
        'status' => $status,
        'total_income' => 0,
        'total_expenses' => 0,
        'total_depreciation' => $total,
        'capped_depreciation' => $capped,
        'deferred_depreciation' => $deferred,
        'previous_deferred' => $previousDeferred,
        'opening_deferred_depreciation' => $openingDeferred,
        'opening_source' => $openingSource,
        'fiscal_result' => 0,
    ]);
}

it('replays the worked example of issue #33: the carryforward keeps the composition of its origin year', function () {
    $property = ddsProperty($this->user);
    ddsBuilding($property, 250_000); // 2 500 €/an
    ddsFurniture($property, 50_000); // 500 €/an

    // N : 3 000 € calculés (2 500 immeuble / 500 meubles), 0 déduit (résultat déjà négatif).
    ddsFiscalYear($this->user, 2024, total: 300_000, capped: 0, deferred: 300_000);

    // N+1 : 3 000 € calculés, 4 000 € déduits dont 1 000 € repris sur le report de N.
    ddsFiscalYear($this->user, 2025, total: 300_000, capped: 400_000, deferred: 200_000, previousDeferred: 300_000);

    $result = $this->service->forUser($this->user);

    expect($result['years'][2024]['deducted']['reintegrable'])->toBe(0)
        ->and($result['years'][2024]['deducted']['furniture'])->toBe(0)
        ->and($result['years'][2024]['stock_end'])->toBe(['reintegrable' => 250_000, 'furniture' => 50_000, 'unallocated' => 0])
        // 2 500 (de l'exercice, déduit en entier) + 1 000 × 2 500/3 000 (du report) = 3 333,33 €
        ->and($result['years'][2025]['deducted']['from_year']['reintegrable'])->toBe(250_000)
        ->and($result['years'][2025]['deducted']['from_carryforward']['reintegrable'])->toBe(83_333)
        ->and($result['years'][2025]['deducted']['reintegrable'])->toBe(333_333)
        ->and($result['years'][2025]['deducted']['furniture'])->toBe(66_667)
        ->and($result['years'][2025]['stock_end'])->toBe(['reintegrable' => 166_667, 'furniture' => 33_333, 'unallocated' => 0]);
});

it('deducts the whole composition of the year when nothing is capped', function () {
    $property = ddsProperty($this->user);
    ddsBuilding($property, 200_000);
    ddsFurniture($property, 100_000);

    ddsFiscalYear($this->user, 2024, total: 300_000, capped: 300_000, deferred: 0);

    $fiscalYear = FiscalYear::withoutGlobalScopes()->where('user_id', $this->user->id)->where('year', 2024)->firstOrFail();
    $result = $this->service->forFiscalYear($fiscalYear);

    expect($result['deducted']['reintegrable'])->toBe(200_000)
        ->and($result['deducted']['furniture'])->toBe(100_000)
        ->and($result['deducted']['unallocated'])->toBe(0)
        ->and($result['stock_end'])->toBe(['reintegrable' => 0, 'furniture' => 0, 'unallocated' => 0]);
});

it('apportions a carried-forward reintegrable amount between several properties', function () {
    $propertyA = ddsProperty($this->user, 'Bien A');
    $propertyB = ddsProperty($this->user, 'Bien B');
    ddsBuilding($propertyA, 200_000);
    ddsBuilding($propertyB, 100_000);

    // N : tout différé (2/3 A, 1/3 B). N+1 : tout de l'année déduit + 150 000 repris sur N.
    ddsFiscalYear($this->user, 2024, total: 300_000, capped: 0, deferred: 300_000);
    ddsFiscalYear($this->user, 2025, total: 300_000, capped: 450_000, deferred: 150_000, previousDeferred: 300_000);

    $result = $this->service->forUser($this->user);
    $properties = collect($result['properties'])->keyBy('property_id');

    expect($properties[$propertyA->id]['by_year'][2025])->toBe(300_000) // 200 000 + 150 000×2/3
        ->and($properties[$propertyB->id]['by_year'][2025])->toBe(150_000) // 100 000 + 150 000×1/3
        ->and($properties[$propertyA->id]['cumulative_reintegrable'])->toBe(300_000)
        ->and($properties[$propertyB->id]['cumulative_reintegrable'])->toBe(150_000);
});

it('treats an opening carried-forward depreciation as unallocated, never guessed', function () {
    $property = ddsProperty($this->user, 'Bien repris');
    ddsBuilding($property, 200_000);
    ddsFurniture($property, 50_000);

    // Reprise : pas d'exercice N-1 dans l'application, 100 000 € de report d'ouverture,
    // entièrement consommés cette année (250 000 de l'année + 100 000 du report = 350 000).
    $fiscalYear = ddsFiscalYear(
        $this->user,
        2024,
        total: 250_000,
        capped: 350_000,
        deferred: 0,
        previousDeferred: 100_000,
        openingDeferred: 100_000,
        openingSource: FiscalYear::OPENING_SOURCE_MANUAL,
    );

    $result = $this->service->forFiscalYear($fiscalYear);

    expect($result['deducted']['from_carryforward'])->toBe(['reintegrable' => 0, 'furniture' => 0, 'unallocated' => 100_000])
        ->and($result['deducted']['reintegrable'])->toBe(200_000)
        ->and($result['deducted']['furniture'])->toBe(50_000)
        ->and($result['deducted']['unallocated'])->toBe(100_000)
        ->and($result['stock_end'])->toBe(['reintegrable' => 0, 'furniture' => 0, 'unallocated' => 0]);
});

it('rescales a closed year composition onto its stored total when the live recompute has since drifted', function () {
    $property = ddsProperty($this->user);
    ddsBuilding($property, 200_000); // recalcul en direct : 300 000 au total (200 000/100 000)
    ddsFurniture($property, 100_000);

    // Clôturé avec 360 000 stockés — un composant modifié depuis (ex. base augmentée) fait
    // diverger le recalcul en direct (300 000). Le stocké fait foi, jamais réécrit.
    $fiscalYear = ddsFiscalYear($this->user, 2024, total: 360_000, capped: 360_000, deferred: 0, status: FiscalYear::STATUS_CLOSED);

    $result = $this->service->forFiscalYear($fiscalYear);

    // Mise à l'échelle exacte : 360 000 × 200 000/300 000 = 240 000, le reste en meubles.
    expect($result['deducted']['reintegrable'])->toBe(240_000)
        ->and($result['deducted']['furniture'])->toBe(120_000)
        ->and($result['deducted']['reintegrable'] + $result['deducted']['furniture'])->toBe(360_000);

    // L'exercice stocké n'a pas bougé.
    expect($fiscalYear->fresh()->total_depreciation)->toBe(360_000);
});

it('keeps the category and carryforward invariants across a whole chain', function () {
    $property = ddsProperty($this->user);
    ddsBuilding($property, 200_000);
    ddsFurniture($property, 50_000);

    ddsFiscalYear($this->user, 2023, total: 250_000, capped: 0, deferred: 250_000);
    ddsFiscalYear($this->user, 2024, total: 250_000, capped: 300_000, deferred: 200_000, previousDeferred: 250_000);
    ddsFiscalYear($this->user, 2025, total: 250_000, capped: 250_000, deferred: 200_000, previousDeferred: 200_000);

    $result = $this->service->forUser($this->user);

    foreach ([2023, 2024, 2025] as $year) {
        $fiscalYear = FiscalYear::withoutGlobalScopes()->where('user_id', $this->user->id)->where('year', $year)->firstOrFail();
        $deducted = $result['years'][$year]['deducted'];
        $stockEnd = $result['years'][$year]['stock_end'];

        expect($deducted['reintegrable'] + $deducted['furniture'] + $deducted['unallocated'])
            ->toBe((int) $fiscalYear->capped_depreciation)
            ->and($stockEnd['reintegrable'] + $stockEnd['furniture'] + $stockEnd['unallocated'])
            ->toBe((int) $fiscalYear->deferred_depreciation);
    }
});

it('never mixes the deductions of two different users', function () {
    $userB = User::factory()->create();

    $propertyA = ddsProperty($this->user, 'Bien A');
    ddsBuilding($propertyA, 200_000);
    ddsFiscalYear($this->user, 2024, total: 200_000, capped: 200_000, deferred: 0);

    $propertyB = ddsProperty($userB, 'Bien B');
    ddsBuilding($propertyB, 900_000);
    ddsFiscalYear($userB, 2024, total: 900_000, capped: 900_000, deferred: 0);

    $resultA = $this->service->forUser($this->user);

    expect($resultA['years'][2024]['deducted']['reintegrable'])->toBe(200_000)
        ->and(collect($resultA['properties'])->pluck('property_id')->all())->toBe([$propertyA->id]);
});
