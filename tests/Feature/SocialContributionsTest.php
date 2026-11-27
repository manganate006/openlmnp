<?php

use App\Filament\Actions\SocialContributionsAction;
use App\Filament\Pages\Simulator;
use App\Filament\Pages\Teledeclaration;
use App\Models\FiscalYear;
use App\Models\Income;
use App\Models\Property;
use App\Models\User;
use App\Services\DepreciationService;
use App\Services\TaxReturnService;
use App\Support\SocialContributions;
use Livewire\Livewire;

/**
 * OP 2941 : loueur en meublé de courte durée au-delà de 23 000 € de recettes.
 *
 * Affilié à la sécurité sociale des indépendants (CSS art. L. 611-1, 6°) même s'il reste LMNP
 * pour l'impôt : son résultat se déclare en 5NM (bénéfice) / 5WE (déficit) de la 2042-C-PRO,
 * et ne supporte pas les prélèvements sociaux de 18,6 % (brochure IR 2026, 2042-C-PRO page 5).
 * La longue durée n'est pas concernée par ce seuil seul.
 */
beforeEach(function () {
    $this->user = User::factory()->create(['mcp_enabled' => true]);
});

function socialProperty(string $rentalType = 'seasonal', ?User $user = null): Property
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
        'acquisition_price' => 20_000_000,
        'notary_fees' => 0,
        'land_percentage' => 15,
        'rental_start_date' => '2021-01-01',
        'rental_type' => $rentalType,
        'is_primary_residence' => false,
    ]);
    app(DepreciationService::class)->generateDefaultComponents($property);

    return $property;
}

function socialIncome(Property $property, int $cents, array $extra = []): Income
{
    return Income::create(array_merge([
        'property_id' => $property->id,
        'income_date' => '2026-06-15',
        'amount' => $cents,
        'platform_fee' => 0,
        'tourist_tax' => 0,
        'source' => 'airbnb',
    ], $extra));
}

function social2042(User $user, int $fiscalResult = 1_000_000, ?bool $override = null): array
{
    $fy = FiscalYear::withoutGlobalScopes()->firstOrCreate(
        ['user_id' => $user->id, 'year' => 2026],
        ['status' => FiscalYear::STATUS_DRAFT],
    );
    $fy->forceFill(['fiscal_result' => $fiscalResult, 'social_contributions_override' => $override])->save();

    return app(TaxReturnService::class)->compute2042($fy->fresh());
}

function socialSimulation(): array
{
    test()->actingAs(test()->user);

    return Livewire::withQueryParams(['year' => 2026])->test(Simulator::class)->instance()->simulationResults();
}

// ---------------------------------------------------------------------------------------------
// Le cas du défaut : courte durée, 30 000 € de recettes
// ---------------------------------------------------------------------------------------------

it('routes a short-term rental above 23 000 € to 5NM and 5WE', function () {
    socialIncome(socialProperty('seasonal'), 3_000_000);

    $benefice = social2042($this->user, 1_000_000);
    expect($benefice['social_contributions'])->toBeTrue()
        ->and($benefice['social_contributions_source'])->toBe(SocialContributions::SOURCE_AUTO)
        ->and($benefice['case_benefice'])->toBe('5NM')
        ->and($benefice['case_deficit'])->toBe('5WE')
        ->and($benefice['is_benefice'])->toBeTrue();

    $deficit = social2042($this->user, -250_000);
    expect($deficit['is_benefice'])->toBeFalse()
        ->and($deficit['case_deficit'])->toBe('5WE')
        ->and($deficit['montant'])->toBe(250_000);
});

it('drops the 18,6 % social levies saving from the simulator above 23 000 € of short-term receipts', function () {
    socialIncome(socialProperty('seasonal'), 3_000_000);

    $r = socialSimulation();

    // Le réel l'emporte bien (amortissements d'un bien à 200 000 €) : sans le correctif,
    // l'écran afficherait une économie de PS de 18,6 % de cet avantage.
    expect($r['recommended'])->toBe('real')
        ->and($r['social_contributions'])->toBeTrue()
        ->and($r['ps_saving'])->toBe('0')
        ->and($r['social_contributions_notice'])->toContain('cotisations sociales')
        ->and($r['social_contributions_notice'])->toContain('18,6 %');

    Livewire::withQueryParams(['year' => 2026])->test(Simulator::class)
        ->assertSee('affilié à la sécurité sociale des indépendants')
        ->assertDontSee('€ de PS');
});

it('shows 5NM and the explanation on the télédéclaration screen', function () {
    socialIncome(socialProperty('seasonal'), 3_000_000);
    $this->actingAs($this->user);

    Livewire::withQueryParams(['year' => 2026])->test(Teledeclaration::class)
        ->assertSee('5NM')
        ->assertSee('Bénéfice LMNP soumis aux cotisations sociales')
        ->assertSee('vous êtes affilié à la sécurité sociale des indépendants');
});

// ---------------------------------------------------------------------------------------------
// Comportement inchangé
// ---------------------------------------------------------------------------------------------

it('keeps 5NA / 5NY and the social levies saving under the threshold (20 000 €)', function () {
    socialIncome(socialProperty('seasonal'), 2_000_000);

    $f = social2042($this->user);
    expect($f['social_contributions'])->toBeFalse()
        ->and($f['case_benefice'])->toBe('5NA')
        ->and($f['case_deficit'])->toBe('5NY');

    $r = socialSimulation();
    expect($r['social_contributions'])->toBeFalse()
        ->and($r['social_contributions_notice'])->toBeNull()
        ->and($r['recommended'])->toBe('real')
        ->and($r['ps_saving'])->not->toBe('0');
});

it('keeps 5NA / 5NY for a long-term furnished rental at 30 000 €', function () {
    socialIncome(socialProperty('long_term'), 3_000_000);

    $f = social2042($this->user);
    expect($f['social_contributions'])->toBeFalse()
        ->and($f['case_benefice'])->toBe('5NA');

    expect(socialSimulation()['ps_saving'])->not->toBe('0');
});

it('requires receipts strictly above 23 000 €', function () {
    socialIncome(socialProperty('seasonal'), SocialContributions::THRESHOLD_CENTS);

    expect(social2042($this->user)['case_benefice'])->toBe('5NA');

    socialIncome(Property::withoutGlobalScopes()->where('user_id', $this->user->id)->first(), 1);

    expect(social2042($this->user)['case_benefice'])->toBe('5NM');
});

it('adds up the short-term receipts of every property of the account, and only of this account', function () {
    socialIncome(socialProperty('seasonal'), 1_500_000);
    socialIncome(socialProperty('mixed'), 1_000_000);
    // Les recettes d'un autre compte ne comptent pas.
    $other = User::factory()->create();
    socialIncome(socialProperty('seasonal', $other), 5_000_000);

    expect(SocialContributions::shortTermReceipts($this->user->id, 2026))->toBe(2_500_000)
        ->and(social2042($this->user)['case_benefice'])->toBe('5NM');
});

it('leaves out long-term properties, rents generated from a lease and other years', function () {
    socialIncome(socialProperty('long_term'), 3_000_000);
    $mixed = socialProperty('mixed');
    socialIncome($mixed, 1_000_000);
    // Loyer généré depuis un bail : `incomes.lease_id` n'a pas de clé étrangère, un identifiant
    // suffit à le marquer comme tel.
    socialIncome($mixed, 2_000_000, ['lease_id' => 4242, 'source' => 'direct']);
    socialIncome($mixed, 3_000_000, ['income_date' => '2025-06-15']);

    expect(SocialContributions::shortTermReceipts($this->user->id, 2026))->toBe(1_000_000)
        ->and(social2042($this->user)['case_benefice'])->toBe('5NA');
});

// ---------------------------------------------------------------------------------------------
// Réglage forcé par exercice
// ---------------------------------------------------------------------------------------------

it('lets the user force the setting either way for one fiscal year', function () {
    socialIncome(socialProperty('seasonal'), 2_000_000);

    $forced = social2042($this->user, 1_000_000, true);
    expect($forced['case_benefice'])->toBe('5NM')
        ->and($forced['social_contributions_source'])->toBe(SocialContributions::SOURCE_FORCED);

    socialIncome(socialProperty('seasonal'), 2_000_000); // 40 000 € au total
    expect(social2042($this->user, 1_000_000, false)['case_benefice'])->toBe('5NA')
        ->and(social2042($this->user, 1_000_000, null)['case_benefice'])->toBe('5NM');
});

it('saves the setting from the télédéclaration screen', function () {
    socialIncome(socialProperty('seasonal'), 2_000_000);
    $fy = FiscalYear::withoutGlobalScopes()->forceCreate(['user_id' => $this->user->id, 'year' => 2026, 'status' => FiscalYear::STATUS_DRAFT]);
    $this->actingAs($this->user);

    $page = Livewire::withQueryParams(['year' => 2026])->test(Teledeclaration::class);

    $page->callAction(SocialContributionsAction::NAME, ['mode' => 'yes'])->assertHasNoActionErrors();
    expect($fy->fresh()->social_contributions_override)->toBeTrue();

    $page->callAction(SocialContributionsAction::NAME, ['mode' => 'auto']);
    expect($fy->fresh()->social_contributions_override)->toBeNull();

    $page->callAction(SocialContributionsAction::NAME, ['mode' => 'no']);
    expect($fy->fresh()->social_contributions_override)->toBeFalse();
});
