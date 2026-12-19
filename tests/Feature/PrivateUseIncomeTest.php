<?php

use App\Models\FiscalYear;
use App\Models\Income;
use App\Models\Property;
use App\Models\User;
use App\Services\AccountingEntryService;
use App\Services\DepreciationService;
use App\Services\FecService;
use App\Services\FiscalYearService;
use App\Support\SocialContributions;

/**
 * Avantage en nature (occupation personnelle, art. 38 CGI, OP 3221).
 *
 * LMNP au réel, résidence secondaire inscrite au bilan, louée l'été et occupée
 * personnellement une partie de l'année : charges et amortissements restent déduits à
 * 100 %, et la valeur locative réelle des périodes d'usage privé entre en produit
 * (BOI-BIC-CHAMP-40-20 § 59 ; CE 16/04/1980 n° 10828). Ce n'est PAS un loyer acquis d'un
 * client (BOI-BIC-CHAMP-40-10 § 110) : exclu du seuil social de 23 000 € et du comparatif
 * micro-BIC, et le plafond de l'art. 39 C s'apprécie sans lui (lecture prudente retenue).
 */
function puiProperty(string $rentalType = 'seasonal', ?User $user = null, int $acquisitionPrice = 20_000_000): Property
{
    $property = Property::forceCreate([
        'user_id' => ($user ?? test()->user)->id,
        'name' => 'Bien ' . $rentalType . ' ' . uniqid(),
        'address' => '1 rue Test',
        'city' => 'Bordeaux',
        'postal_code' => '33000',
        'type' => 'apartment',
        'total_area' => 50,
        'rented_area' => 50,
        'acquisition_date' => '2020-01-01',
        'acquisition_price' => $acquisitionPrice,
        'notary_fees' => 0,
        'land_percentage' => 15,
        'rental_start_date' => '2021-01-01',
        'rental_type' => $rentalType,
        'is_primary_residence' => false,
    ]);

    return $property;
}

function puiIncome(Property $property, int $cents, string $nature = Income::NATURE_RENT, array $extra = []): Income
{
    return Income::create(array_merge([
        'property_id' => $property->id,
        'income_date' => '2026-07-15',
        'amount' => $cents,
        'nature' => $nature,
        'source' => 'airbnb',
        'platform_fee' => 1000,
        'tva_rate' => 1000,
    ], $extra));
}

beforeEach(function () {
    $this->user = User::factory()->create();
});

// ---------------------------------------------------------------------------------------------
// Modèle : les champs sans objet sont forcés, quoi qu'on ait tenté d'y mettre.
// ---------------------------------------------------------------------------------------------

it('forces neutral source, platform fee and VAT for a private-use income regardless of input', function () {
    $property = puiProperty();

    $income = puiIncome($property, 300_000, Income::NATURE_PRIVATE_USE, [
        'source' => 'airbnb',
        'platform_fee' => 5_000,
        'tva_rate' => 2000,
    ]);

    expect($income->source)->toBe(Income::SOURCE_OTHER)
        ->and($income->platform_fee)->toBe(0)
        ->and($income->tva_rate)->toBe(0)
        ->and($income->amount_ht)->toBe(300_000)
        ->and($income->tva_collected)->toBe(0);
});

it('leaves an ordinary rent income untouched', function () {
    $property = puiProperty();
    $income = puiIncome($property, 150_000);

    expect($income->nature)->toBe(Income::NATURE_RENT)
        ->and($income->source)->toBe('airbnb')
        ->and($income->platform_fee)->toBe(1_000);
});

// ---------------------------------------------------------------------------------------------
// Écritures comptables : 108 / 706, jamais 512 ni 622.
// ---------------------------------------------------------------------------------------------

it('records a 108/706 entry for a private-use income, never 512 nor 622', function () {
    $property = puiProperty();
    puiIncome($property, 300_000, Income::NATURE_PRIVATE_USE);

    $fy = FiscalYear::forceCreate(['user_id' => $this->user->id, 'year' => 2026, 'status' => 'draft']);
    app(AccountingEntryService::class)->generateForFiscalYear($fy);

    $debit108 = $fy->accountingEntries()->where('account_code', '108')->first();
    $credit706 = $fy->accountingEntries()->where('account_code', '706')->first();

    expect($debit108)->not->toBeNull()
        ->and((int) $debit108->debit)->toBe(300_000)
        ->and((int) $debit108->credit)->toBe(0)
        ->and($debit108->label)->toBe('Occupation personnelle - valeur locative')
        ->and($credit706)->not->toBeNull()
        ->and((int) $credit706->credit)->toBe(300_000)
        ->and($debit108->piece_ref)->toBe($credit706->piece_ref);

    expect($fy->accountingEntries()->where('account_code', '512')->exists())->toBeFalse()
        ->and($fy->accountingEntries()->where('account_code', '622')->exists())->toBeFalse();

    // Toujours équilibré.
    expect($fy->accountingEntries()->sum('debit'))->toBe($fy->accountingEntries()->sum('credit'));
});

it('keeps ordinary rent entries (512/706, 622 if a commission) unaffected', function () {
    $property = puiProperty();
    puiIncome($property, 200_000, Income::NATURE_RENT, ['platform_fee' => 6_000]);

    $fy = FiscalYear::forceCreate(['user_id' => $this->user->id, 'year' => 2026, 'status' => 'draft']);
    app(AccountingEntryService::class)->generateForFiscalYear($fy);

    expect($fy->accountingEntries()->where('account_code', '512')->exists())->toBeTrue()
        ->and($fy->accountingEntries()->where('account_code', '622')->exists())->toBeTrue()
        ->and($fy->accountingEntries()->where('account_code', '108')->exists())->toBeFalse();
});

it('labels account 108 in the FEC export', function () {
    $property = puiProperty();
    puiIncome($property, 300_000, Income::NATURE_PRIVATE_USE);

    $fy = FiscalYear::forceCreate(['user_id' => $this->user->id, 'year' => 2026, 'status' => 'draft']);
    app(AccountingEntryService::class)->generateForFiscalYear($fy);

    $content = app(FecService::class)->render($fy->fresh());

    expect($content)->toContain('108')
        ->and($content)->toContain("Compte de l'exploitant");
});

// ---------------------------------------------------------------------------------------------
// Seuil social de 23 000 € : exclu (BOI-BIC-CHAMP-40-10 § 110).
// ---------------------------------------------------------------------------------------------

it('excludes the private-use advantage from the 23 000 € social threshold', function () {
    $property = puiProperty('seasonal');
    puiIncome($property, 2_100_000); // 21 000 € de loyers
    puiIncome($property, 300_000, Income::NATURE_PRIVATE_USE); // 3 000 € d'avantage

    expect(SocialContributions::shortTermReceipts($this->user->id, 2026))->toBe(2_100_000)
        ->and(SocialContributions::isSubject($this->user->id, 2026))->toBeFalse();
});

it('still affiliates once the RENT alone crosses 23 000 €, advantage aside', function () {
    $property = puiProperty('seasonal');
    puiIncome($property, 2_400_000); // 24 000 € de loyers
    puiIncome($property, 500_000, Income::NATURE_PRIVATE_USE);

    expect(SocialContributions::shortTermReceipts($this->user->id, 2026))->toBe(2_400_000)
        ->and(SocialContributions::isSubject($this->user->id, 2026))->toBeTrue();
});

// ---------------------------------------------------------------------------------------------
// Résultat fiscal : l'avantage reste un PRODUIT, compté en totalité.
// ---------------------------------------------------------------------------------------------

it('counts the private-use advantage as a product of the fiscal result', function () {
    $property = puiProperty();
    puiIncome($property, 100_000, Income::NATURE_RENT, ['platform_fee' => 0]); // 1 000 € de loyers

    $totalsWithoutAdvantage = app(FiscalYearService::class)->computeTotals(
        new FiscalYear(['user_id' => $this->user->id, 'year' => 2026])
    );

    puiIncome($property, 50_000, Income::NATURE_PRIVATE_USE); // 500 € d'avantage

    $totalsWithAdvantage = app(FiscalYearService::class)->computeTotals(
        new FiscalYear(['user_id' => $this->user->id, 'year' => 2026])
    );

    expect($totalsWithAdvantage['total_income'] - $totalsWithoutAdvantage['total_income'])->toBe(50_000)
        ->and($totalsWithAdvantage['fiscal_result'] - $totalsWithoutAdvantage['fiscal_result'])->toBe(50_000);
});

it('excludes the private-use advantage from the micro-BIC comparison base', function () {
    $property = puiProperty();
    puiIncome($property, 100_000, Income::NATURE_RENT, ['platform_fee' => 0]);
    puiIncome($property, 50_000, Income::NATURE_PRIVATE_USE);

    $comparison = app(FiscalYearService::class)->compareMicroBicVsReal($this->user, 2026, '50');

    expect((int) $comparison['gross_income'])->toBe(100_000);
});

it('keeps the private-use advantage out of the dashboard micro-BIC estimate', function () {
    $this->actingAs($this->user);
    $property = puiProperty();
    puiIncome($property, 100_000, Income::NATURE_RENT, ['platform_fee' => 0]);

    $method = new ReflectionMethod(\App\Filament\Widgets\FiscalOverview::class, 'calculateYear');
    $widget = new \App\Filament\Widgets\FiscalOverview();
    $before = $method->invoke($widget, collect([$property]), 2026);

    puiIncome($property, 50_000, Income::NATURE_PRIVATE_USE);
    $after = $method->invoke($widget, collect([$property->fresh()]), 2026);

    // Les recettes affichées comptent l'avantage (produit du réel), le repère micro-BIC non.
    expect($after['totalIncome'])->toBe($before['totalIncome'] + 50_000)
        ->and($after['microBicResult'])->toBe($before['microBicResult'])
        ->and($after['microBicAvailable'])->toBe($before['microBicAvailable']);
});

// ---------------------------------------------------------------------------------------------
// Plafond art. 39 C : apprécié HORS avantage (lecture prudente, l'excédent reste reportable).
// ---------------------------------------------------------------------------------------------

it('caps depreciation as if the private-use advantage did not exist, excess remains carried forward', function () {
    $property = puiProperty('seasonal', null, 50_000_000); // 500 000 € : amortissement annuel >> loyers
    app(DepreciationService::class)->generateDefaultComponents($property);

    // Loyers seuls très inférieurs à l'amortissement disponible : le plafond mord à coup sûr.
    puiIncome($property, 50_000, Income::NATURE_RENT, ['platform_fee' => 0]); // 500 €

    $totalsBefore = app(FiscalYearService::class)->computeTotals(
        new FiscalYear(['user_id' => $this->user->id, 'year' => 2026])
    );

    expect($totalsBefore['capped_depreciation'])->toBe(50_000)
        ->and($totalsBefore['deferred_depreciation'])->toBeGreaterThan(0);

    // Un avantage en nature bien plus gros que les loyers : s'il élargissait le plafond, la
    // dotation déduite grimperait d'autant. Il ne doit RIEN changer au plafond.
    puiIncome($property, 2_000_000, Income::NATURE_PRIVATE_USE); // 20 000 €

    $totalsAfter = app(FiscalYearService::class)->computeTotals(
        new FiscalYear(['user_id' => $this->user->id, 'year' => 2026])
    );

    expect($totalsAfter['capped_depreciation'])->toBe($totalsBefore['capped_depreciation'])
        ->and($totalsAfter['deferred_depreciation'])->toBe($totalsBefore['deferred_depreciation'])
        // Le résultat fiscal, lui, encaisse l'avantage en totalité.
        ->and($totalsAfter['fiscal_result'] - $totalsBefore['fiscal_result'])->toBe(2_000_000)
        ->and($totalsAfter['total_income'] - $totalsBefore['total_income'])->toBe(2_000_000);
});

// ---------------------------------------------------------------------------------------------
// Isolation multi-utilisateurs.
// ---------------------------------------------------------------------------------------------

it('never mixes another account\'s private-use advantage into this one\'s totals', function () {
    $property = puiProperty();
    puiIncome($property, 100_000, Income::NATURE_RENT, ['platform_fee' => 0]);

    $other = User::factory()->create();
    $otherProperty = puiProperty('seasonal', $other);
    puiIncome($otherProperty, 9_000_000, Income::NATURE_PRIVATE_USE);

    $totals = app(FiscalYearService::class)->computeTotals(
        new FiscalYear(['user_id' => $this->user->id, 'year' => 2026])
    );

    expect($totals['total_income'])->toBe(100_000);
});
