<?php

use App\Filament\Pages\RepriseDossier;
use App\Models\Property;
use App\Models\PropertyComponent;
use App\Models\User;
use App\Services\AccountingEntryService;
use App\Services\DepreciationService;
use App\Services\FiscalYearService;
use App\Services\TaxReturnService;
use Livewire\Livewire;

/*
 * Un usufruit temporaire que le cabinet range en immobilisations incorporelles et amortit sur
 * une durée non entière. Jusqu'à la 2.7.1 : aucune catégorie pour le saisir, une ligne de
 * liasse toujours prise pour des frais d'acquisition, et une dotation qui continuait après
 * la fin de la valeur. Montants inventés : 60 000 € à 8 000 € par an, soit 7,5 ans.
 */
function usufructProperty(User $user): Property
{
    return Property::forceCreate([
        'user_id' => $user->id,
        'name' => 'Bien démembré',
        'address' => '1 rue Test',
        'city' => 'Paris',
        'postal_code' => '75001',
        'type' => 'apartment',
        'total_area' => 100,
        'rented_area' => 100,
        'acquisition_date' => '2020-01-01',
        'acquisition_price' => 20_000_000,
        'notary_fees' => 0,
        'agency_fees' => 0,
        'market_value' => null,
        'land_percentage' => 10,
        'rental_start_date' => '2020-01-01',
        'rental_type' => 'seasonal',
        'is_primary_residence' => false,
    ]);
}

function usufructComponent(Property $property, array $overrides = []): PropertyComponent
{
    return $property->components()->create(array_merge([
        'name' => 'Usufruit temporaire',
        'percentage' => 0,
        'duration_years' => 8,
        'base_amount' => 6_000_000,
        'annual_depreciation' => 800_000,
        'base_source' => PropertyComponent::BASE_SOURCE_MANUAL,
        'cerfa_category' => PropertyComponent::CERFA_CATEGORY_INTANGIBLE,
        'sort_order' => 1,
    ], $overrides));
}

/** @return array<int, int> dotation par année */
function usufructPlan(Property $property): array
{
    $plan = app(DepreciationService::class)->planForProperty($property->fresh())[0];

    return array_column($plan['years'], 'annual', 'year');
}

function usufructWizard(User $user, array $rows): \Livewire\Features\SupportTesting\Testable
{
    return Livewire::test(RepriseDossier::class)
        ->set('step', 3)
        ->set('propertyId', Property::withoutGlobalScopes()->where('user_id', $user->id)->value('id'))
        ->set('method', RepriseDossier::METHOD_AI)
        ->set('liasseAnalysis', [
            'document_type' => 'liasse_2033',
            'confidence' => 0.9,
            'values' => [],
            'rows' => array_map(fn (array $row) => $row + [
                'base' => 6_000_000, 'annual' => 800_000, 'duration_years' => 7, 'cumul' => 1_600_000,
                'cerfa_category' => PropertyComponent::CERFA_CATEGORY_INTANGIBLE, 'confidence' => 0.9,
            ], $rows),
            'file_path' => 'documents/1/ai-staging/liasse-test.pdf',
            'file_name' => 'liasse-test.pdf',
        ]);
}

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->actingAs($this->user);
    $this->property = usufructProperty($this->user);
});

it('declares an intangible component in 014/016 and 410/500 without counting it twice', function () {
    usufructComponent($this->property);
    $this->property->components()->create([
        'name' => 'Gros œuvre', 'percentage' => 0, 'duration_years' => 50, 'base_amount' => 10_000_000,
        'base_source' => PropertyComponent::BASE_SOURCE_MANUAL, 'sort_order' => 2,
    ]);

    $service = app(TaxReturnService::class);
    $properties = Property::withoutGlobalScopes()->whereKey($this->property->id)->get();
    $fiscalYear = app(FiscalYearService::class)->getOrCreate($this->user, 2021);
    $a = $service->compute2033A($fiscalYear, $properties, 2021);
    $c = $service->compute2033C($properties, 2021);

    expect($a['014'])->toBe(6_000_000)
        ->and($a['016'])->toBe(1_600_000)
        // Le bien vaut 200 000 €, terrain compris : l'usufruit en sort, il ne s'y ajoute pas.
        ->and($a['028'])->toBe(14_000_000)
        ->and($a['030'])->toBe(400_000)
        ->and($a['044'])->toBe(20_000_000)
        ->and($a['048'])->toBe(2_000_000)
        ->and($c['categories']['incorporelles']['brut'])->toBe($a['014'])
        ->and($c['categories']['incorporelles']['cumul'])->toBe($a['016'])
        ->and($c['total_dotation'])->toBe($service->compute2033B($fiscalYear, $properties, 2021)['254']);
});

it('books an intangible component on its own accounts in the FEC', function () {
    usufructComponent($this->property);
    $this->property->components()->create([
        'name' => 'Gros œuvre', 'percentage' => 0, 'duration_years' => 50, 'base_amount' => 10_000_000,
        'base_source' => PropertyComponent::BASE_SOURCE_MANUAL, 'sort_order' => 2,
    ]);

    $entries = collect(app(AccountingEntryService::class)
        ->build(app(FiscalYearService::class)->getOrCreate($this->user, 2021)));

    expect((int) $entries->where('account_code', '68111')->sum('debit'))->toBe(800_000)
        ->and((int) $entries->where('account_code', '2808')->sum('credit'))->toBe(800_000)
        ->and((int) $entries->where('account_code', '68112')->sum('debit'))->toBe(200_000)
        ->and((int) $entries->where('account_code', '28188')->sum('credit'))->toBe(0);
});

it('ends the plan on the value when the firm depreciated over a fraction of a year', function () {
    usufructComponent($this->property);

    // 7 annuités pleines, puis les 4 000 € restants, puis rien.
    expect(usufructPlan($this->property))
        ->toBe(array_fill(2020, 7, 800_000) + [2027 => 400_000])
        ->and(array_sum(usufructPlan($this->property)))->toBe(6_000_000);
});

it('counts the opening cumul of the firm when it ends the plan', function () {
    // Le cabinet a déjà amorti 2020 à 2022, 1 000 € de moins que trois annuités pleines.
    usufructComponent($this->property, [
        'opening_accumulated_depreciation' => 2_300_000,
        'opening_accumulated_year' => 2022,
    ]);

    expect(usufructPlan($this->property))
        ->toBe([2023 => 800_000, 2024 => 800_000, 2025 => 800_000, 2026 => 800_000, 2027 => 500_000]);

    $line = app(DepreciationService::class)->depreciationDetailForYear($this->property->fresh(), 2030)[0];

    expect((int) $line['cumul'])->toBe(6_000_000)->and((int) $line['annual'])->toBe(0);
});

it('stops a plan started during the year on the value too', function () {
    usufructComponent($this->property, ['depreciation_start_date' => '2020-07-01']);

    $plan = usufructPlan($this->property);

    expect(array_sum($plan))->toBe(6_000_000)
        ->and(array_key_last($plan))->toBe(2027)
        ->and(min($plan))->toBeGreaterThan(0);
});

it('leaves a plan that fits its value untouched', function () {
    usufructComponent($this->property, ['duration_years' => 7]);

    // 7 × 8 000 € = 56 000 € : la dotation du cabinet fait foi, rien n'est ajouté.
    expect(usufructPlan($this->property))->toBe(array_fill(2020, 7, 800_000));
});

it('offers the intangible line for components, not for works nor furniture', function () {
    expect(PropertyComponent::cerfaCategoryLabels())->toHaveKey(PropertyComponent::CERFA_CATEGORY_INTANGIBLE)
        ->and(PropertyComponent::tangibleCategoryLabels())->not->toHaveKey(PropertyComponent::CERFA_CATEGORY_INTANGIBLE)
        ->and(PropertyComponent::tangibleCategoryLabels())->toHaveCount(4);
});

it('recognises an usufruct, but not the fees paid to acquire it', function (string $label, bool $expected) {
    expect(PropertyComponent::namesUsufruct($label))->toBe($expected);
})->with([
    ['Usufruit temporaire', true],
    ['Acquisition usufruit', true],
    ['Frais d\'acquisition de l\'usufruit', false],
    ['Honoraires notaire usufruit', false],
    ['Immobilisations incorporelles', false],
]);

it('copies an usufruct read on the liasse as an intangible component', function () {
    usufructWizard($this->user, [['label' => 'Usufruit temporaire']])
        ->assertDontSee('Ce ne sont pas des frais')
        ->call('applyLiasse')
        ->assertSet('liasseError', null)
        ->assertSet('liasseApplied', true);

    $component = PropertyComponent::withoutGlobalScopes()->where('property_id', $this->property->id)->sole();

    expect($component->cerfa_category)->toBe(PropertyComponent::CERFA_CATEGORY_INTANGIBLE)
        ->and((int) $component->base_amount)->toBe(6_000_000)
        ->and((int) $component->annual_depreciation)->toBe(800_000)
        // 7,5 ans lus « 7 » : l'année supérieure, pour que le reliquat soit amorti.
        ->and($component->duration_years)->toBe(8)
        ->and((int) $component->opening_accumulated_depreciation)->toBe(1_600_000);
});

it('leaves an ambiguous intangible line aside until the user takes it back', function () {
    $rows = [
        ['label' => 'Immobilisations incorporelles'],
        ['label' => 'Frais de notaire'],
        ['label' => 'Constructions', 'base' => 10_000_000, 'annual' => 200_000, 'duration_years' => 50,
            'cerfa_category' => PropertyComponent::CERFA_CATEGORY_CONSTRUCTIONS],
    ];
    $names = fn () => PropertyComponent::withoutGlobalScopes()
        ->where('property_id', $this->property->id)->orderBy('sort_order')->pluck('name')->all();

    usufructWizard($this->user, $rows)->call('applyLiasse')->assertSet('liasseApplied', true);
    expect($names())->toBe(['Constructions']);

    usufructWizard($this->user, $rows)
        ->assertSee('Ce ne sont pas des frais d\'acquisition : reprendre')
        // Des frais nommés, une autre rubrique ou un index inventé ne se reprennent pas.
        ->call('toggleLiasseIntangible', 1)
        ->call('toggleLiasseIntangible', 2)
        ->call('toggleLiasseIntangible', 99)
        ->assertSet('liasseKeptIntangibles', [])
        ->call('toggleLiasseIntangible', 0)
        ->assertSet('liasseKeptIntangibles', [0])
        ->assertSee('Ce sont mes frais d\'acquisition : écarter')
        ->call('applyLiasse')
        ->assertSet('liasseApplied', true);

    expect($names())->toBe(['Immobilisations incorporelles', 'Constructions']);
});
