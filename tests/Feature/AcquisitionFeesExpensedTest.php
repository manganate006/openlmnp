<?php

use App\Models\Expense;
use App\Models\Property;
use App\Models\User;
use App\Services\DepreciationService;
use App\Services\FiscalYearService;
use App\Services\TaxReturnService;

/**
 * Frais d'acquisition « passés en charges » : le réglage ne crée pas la charge. Sans saisie, ils
 * ne seraient déduits nulle part, et la liasse doit le dire.
 */
function expensedFeesProperty(User $user, array $overrides = []): Property
{
    $property = Property::withoutGlobalScopes()->create(array_merge([
        'user_id' => $user->id,
        'name' => 'Studio passé en charges',
        'address' => '1 rue des Tests',
        'city' => 'Lyon',
        'postal_code' => '69001',
        'type' => 'apartment',
        'total_area' => 24,
        'rented_area' => 24,
        'acquisition_date' => '2025-11-15',
        'acquisition_price' => 15_000_000,
        'notary_fees' => 1_140_000,
        'land_percentage' => 15,
        'rental_start_date' => '2026-01-10',
        'rental_type' => 'seasonal',
        'is_primary_residence' => false,
    ], $overrides))->fresh();

    app(DepreciationService::class)->generateDefaultComponents($property);

    return $property->fresh();
}

/** Les contrôles tels que l'écran Télédéclaration les demande. */
function feesChecks(User $user, int $year): array
{
    $tax = app(TaxReturnService::class);
    $properties = Property::all();
    $fiscalYear = app(FiscalYearService::class)->getOrCreate($user, $year);
    $b = $tax->compute2033B($fiscalYear, $properties, $year);

    return $tax->checks(
        $tax->compute2033A($fiscalYear, $properties, $year, $b['310']), $b,
        $tax->compute2033C($properties, $year), $properties, year: $year,
    );
}

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->actingAs($this->user);
});

it('avertit quand les frais passés en charges ne sont saisis nulle part', function () {
    $property = expensedFeesProperty($this->user, [
        'acquisition_date' => '2026-07-20', 'rental_start_date' => '2026-09-01',
        'acquisition_fees_treatment' => Property::ACQUISITION_FEES_EXPENSED,
    ]);
    $check = fn (int $year = 2026) => collect(feesChecks($this->user, $year))->firstWhere('id', 'frais_en_charges');
    $expense = fn (int $cents, string $date) => Expense::create([
        'property_id' => $property->id, 'expense_date' => $date, 'category' => Expense::CATEGORY_OTHER,
        'description' => 'Frais d\'acquisition', 'amount' => $cents, 'is_dedicated' => true,
    ]);

    expect($check()['status'])->toBe(TaxReturnService::CHECK_WARNING)
        ->and($check()['message'])->toContain('Studio passé en charges')->toContain('ne crée pas cette charge')
        // Seule l'année de l'achat est concernée.
        ->and($check(2027))->toBeNull();

    $expense(1_139_999, '2026-07-20');
    expect($check())->not->toBeNull();
    $expense(1, '2026-07-21');
    expect($check())->toBeNull();
});

it('ne réclame pas la charge de frais amortis ou payés avant une valeur vénale', function (array $overrides) {
    expensedFeesProperty($this->user, $overrides + ['acquisition_date' => '2026-01-05']);

    expect(collect(feesChecks($this->user, 2026))->firstWhere('id', 'frais_en_charges'))->toBeNull();
})->with([
    'amortis' => [['acquisition_fees_treatment' => 'amortized']],
    'intégrés' => [['acquisition_fees_treatment' => 'capitalized']],
    'valeur vénale' => [['acquisition_fees_treatment' => 'expensed', 'market_value' => 16_000_000, 'market_value_date' => '2026-01-10']],
]);

it('montre le contrôle sur l\'écran Télédéclaration', function () {
    expensedFeesProperty($this->user, ['acquisition_date' => '2026-01-05', 'acquisition_fees_treatment' => 'expensed']);

    Livewire\Livewire::test(App\Filament\Pages\Teledeclaration::class)->set('year', 2026)
        ->assertSee('OpenLMNP ne crée pas cette charge');
});
