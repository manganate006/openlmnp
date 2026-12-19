<?php

use App\Filament\Pages\FiscalYearWizard;
use App\Filament\Pages\Projection;
use App\Models\Income;
use App\Models\Property;
use App\Models\User;
use App\Services\DepreciationService;
use Illuminate\Support\Facades\Auth;

/**
 * Avantage en nature (occupation personnelle, OP 3221) dans les écrans qui refont leur propre
 * calcul au lieu de passer par FiscalYearService : l'assistant de clôture et la projection.
 * Trouvé au parcours de la bêta 2.7.0 (19/12/2026) : l'assistant annonçait un micro-BIC calculé
 * sur loyers + avantage (12 000 € au lieu de 10 500 € pour 21 000 € de loyers et 3 000 €
 * d'occupation personnelle). L'avantage reste un produit du réel, mais il sort du micro-BIC et du
 * plafond de l'art. 39 C, comme dans FiscalYearService.
 */
function puwpSetup(int $acquisitionPrice, int $rentCents, int $privateUseCents, bool $components = true): Property
{
    $user = User::factory()->create();

    $property = Property::forceCreate([
        'user_id' => $user->id, 'name' => 'Villa test', 'address' => '1 chemin test', 'city' => 'Sarlat',
        'postal_code' => '24200', 'type' => 'house', 'total_area' => 100, 'rented_area' => 100,
        'acquisition_date' => '2020-01-01', 'acquisition_price' => $acquisitionPrice, 'notary_fees' => 0,
        'agency_fees' => 0, 'acquisition_fees_treatment' => Property::ACQUISITION_FEES_AMORTIZED,
        'acquisition_fees_duration' => 20, 'land_percentage' => 15, 'rental_start_date' => '2020-01-01',
        'rental_type' => 'seasonal', 'tva_regime' => Property::TVA_EXEMPT, 'is_primary_residence' => false,
    ]);

    if ($components) {
        app(DepreciationService::class)->generateDefaultComponents($property);
    }

    Income::create([
        'property_id' => $property->id, 'income_date' => '2026-07-15', 'amount' => $rentCents,
        'tva_rate' => 0, 'source' => Income::SOURCE_AIRBNB,
    ]);
    if ($privateUseCents > 0) {
        Income::create([
            'property_id' => $property->id, 'income_date' => '2026-09-15', 'amount' => $privateUseCents,
            'nature' => Income::NATURE_PRIVATE_USE,
        ]);
    }

    Auth::login($user);

    return $property;
}

function puwpWizard(): FiscalYearWizard
{
    $page = new FiscalYearWizard;
    $page->data = ['year' => 2026];

    return $page;
}

function puwpCall(object $page, string $method): mixed
{
    $m = new ReflectionMethod($page, $method);

    return $m->invoke($page);
}

it('bases the wizard micro-BIC comparison on rents only, not on the private-use advantage', function () {
    puwpSetup(30_000_000, 2_100_000, 300_000, components: false);

    $html = puwpCall(puwpWizard(), 'buildMicroBicComparisonHtml')->toHtml();

    expect($html)->toContain('10&nbsp;500,00')
        ->not->toContain('12&nbsp;000,00');
});

it('computes the wizard depreciation ceiling without the private-use advantage', function () {
    // Gros bien, loyers modestes : la dotation dépasse le résultat, le plafond mord.
    $property = puwpSetup(80_000_000, 1_000_000, 0);
    $before = puwpCall(puwpWizard(), 'getCappedDepreciation');

    Income::create([
        'property_id' => $property->id, 'income_date' => '2026-09-15', 'amount' => 300_000,
        'nature' => Income::NATURE_PRIVATE_USE,
    ]);
    $wizard = puwpWizard();

    expect(puwpCall($wizard, 'getCappedDepreciation'))->toBe($before)
        // Le résultat, lui, compte l'avantage en totalité.
        ->and(puwpCall($wizard, 'getFiscalResult'))->toBe(300_000);
});

it('keeps the private-use advantage out of the projection micro-BIC and ceiling', function () {
    $property = puwpSetup(80_000_000, 1_000_000, 0);
    $page = new Projection;
    $page->startYear = 2026;
    $page->projectionYears = 1;
    $before = $page->projectionData()['rows'][0] ?? $page->projectionData()[0];

    Income::create([
        'property_id' => $property->id, 'income_date' => '2026-09-15', 'amount' => 300_000,
        'nature' => Income::NATURE_PRIVATE_USE,
    ]);
    $page = new Projection;
    $page->startYear = 2026;
    $page->projectionYears = 1;
    $after = $page->projectionData()['rows'][0] ?? $page->projectionData()[0];

    expect($after['income'])->toBe($before['income'] + 300_000)
        ->and($after['micro_bic_50'])->toBe($before['micro_bic_50'])
        ->and($after['capped'])->toBe($before['capped'])
        ->and($after['fiscal_result'])->toBe($before['fiscal_result'] + 300_000);
});
