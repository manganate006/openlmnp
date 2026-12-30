<?php

use App\Filament\Widgets\AirbnbNetImportNotice;
use App\Models\FiscalYear;
use App\Models\Income;
use App\Models\Property;
use App\Models\User;
use App\Services\AirbnbImportService;
use App\Services\AirbnbNetImportRepairService;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;

/**
 * Recettes Airbnb importées au montant net de la commission (avant 2.7.1) : détection,
 * correction par le loueur (encart) et par l'administrateur (commande).
 *
 * Les montants ci-dessous ont la FORME de l'export réel qui a révélé le défaut (commission
 * = 3,6 % du brut à moins de 2 centimes près, « Montant » = brut − commission), mais toutes
 * les valeurs et tous les codes de réservation sont INVENTÉS : aucune donnée réelle dans ce
 * dépôt public (garde-donnees-reelles.py).
 */
function netImportProperty(User $user): Property
{
    return Property::forceCreate([
        'user_id' => $user->id,
        'name' => 'Rez-de-villa',
        'address' => '1 rue Test',
        'city' => 'Nice',
        'postal_code' => '06000',
        'type' => 'house',
        'total_area' => 60,
        'rented_area' => 60,
        'acquisition_date' => '2020-01-01',
        'acquisition_price' => 30000000,
        'notary_fees' => 0,
        'land_percentage' => 15,
        'rental_start_date' => '2023-01-01',
        'rental_type' => 'seasonal',
        'is_primary_residence' => false,
    ]);
}

/** Recette telle que l'enregistrait la 2.7.0 depuis l'historique des transactions. */
function legacyNetIncome(Property $property, string $date, int $net, int $fee, string $ref): Income
{
    return Income::create([
        'property_id' => $property->id,
        'income_date' => $date,
        'amount' => $net,
        'platform_fee' => $fee,
        'tourist_tax' => 0,
        'source' => Income::SOURCE_AIRBNB,
        'reservation_ref' => $ref,
    ]);
}

beforeEach(function () {
    $this->user = User::factory()->create(['onboarding_dismissed_at' => now()]);
    $this->property = netImportProperty($this->user);
});

// === Détection ===

it('reconnaît une recette au montant net, et laisse une recette au brut', function (int $amount, int $fee, bool $net) {
    expect(AirbnbNetImportRepairService::isNetAmount($amount, $fee))->toBe($net);
})->with([
    'net, frais partagés 3,6 %' => [28920, 1080, true],
    'brut, frais partagés 3,6 %'             => [30000, 1080, false],
    'net, gros séjour, arrondi Airbnb de 1,8 centime' => [173570, 6480, true],
    'brut, même séjour'                      => [180050, 6480, false],
    'net, frais hôte seul 18,6 %'            => [81400, 18600, true],
    'brut, frais hôte seul 18,6 %'           => [100000, 18600, false],
    'brut recalculé au taux du bien (export Réservations)' => [20747, 747, false],
    'net, petit séjour (1,62 € de commission)' => [4338, 162, true],
    'commission de 1 € qui colle aux deux lectures : non retenue' => [2700, 100, false],
    'commission à un autre taux (10 %)'      => [90000, 10000, false],
    'sans commission'                        => [28920, 0, false],
]);

it('ne retient que les recettes Airbnb importées, pas les saisies ni les autres plateformes', function () {
    legacyNetIncome($this->property, '2026-04-30', 28920, 1080, 'NET0001');
    Income::create(['property_id' => $this->property->id, 'income_date' => '2026-05-10', 'amount' => 28920, 'platform_fee' => 1080, 'source' => Income::SOURCE_AIRBNB]);
    Income::create(['property_id' => $this->property->id, 'income_date' => '2026-05-11', 'amount' => 28920, 'platform_fee' => 1080, 'source' => Income::SOURCE_BOOKING, 'reservation_ref' => 'BK1']);
    Income::create(['property_id' => $this->property->id, 'income_date' => '2026-05-12', 'amount' => 30000, 'platform_fee' => 1080, 'source' => Income::SOURCE_AIRBNB, 'reservation_ref' => 'OK1']);

    $affected = app(AirbnbNetImportRepairService::class)->affectedIncomes($this->user->id);

    expect($affected->pluck('reservation_ref')->all())->toBe(['NET0001']);
});

it('ne voit pas les recettes d\'un autre compte', function () {
    $other = User::factory()->create();
    legacyNetIncome(netImportProperty($other), '2026-04-30', 28920, 1080, 'AUTRE1');

    expect(app(AirbnbNetImportRepairService::class)->summary($this->user->id))->toBe([]);
});

it('ne signale plus rien sur un import fait avec la 2.7.1', function () {
    $csv = "Date,Type,Code de confirmation,Devise,Montant,Frais de service,Revenus bruts,Année des revenus\n"
        . "2026-04-30,Réservation,NET0001,EUR,289.20,10.80,300.00,2026\n"
        . "2026-05-20,Réservation,NET0004,EUR,241.00,9.00,250.00,2026\n";

    (new AirbnbImportService())->import(UploadedFile::fake()->createWithContent('t.csv', $csv), $this->property);

    expect(Income::count())->toBe(2)
        ->and(app(AirbnbNetImportRepairService::class)->summary($this->user->id))->toBe([]);
});

// === Correction ===

it('corrige les exercices ouverts, recalcule le brouillon et n\'écrit jamais un exercice clôturé', function () {
    $open = legacyNetIncome($this->property, '2026-04-30', 28920, 1080, 'NET0001');
    $closed = legacyNetIncome($this->property, '2025-03-28', 144600, 5400, 'NET0002');
    FiscalYear::forceCreate(['user_id' => $this->user->id, 'year' => 2025, 'status' => FiscalYear::STATUS_CLOSED, 'total_income' => 144600]);
    // Recettes nettes de l'exercice telles que les calculait la 2.7.0 : commission retirée deux fois.
    $draft = FiscalYear::forceCreate(['user_id' => $this->user->id, 'year' => 2026, 'status' => FiscalYear::STATUS_DRAFT, 'total_income' => 27840]);

    $result = app(AirbnbNetImportRepairService::class)->repair($this->user->id);

    expect($result)->toBe(['corrected' => 1, 'years' => [2026], 'skipped_closed' => [2025]])
        ->and((int) $open->refresh()->amount)->toBe(30000)
        ->and((int) $open->platform_fee)->toBe(1080)
        ->and((int) $closed->refresh()->amount)->toBe(144600)
        // Recalculé : le net de l'exercice retombe sur le virement d'Airbnb (300,00 − 10,80).
        ->and((int) $draft->refresh()->total_income)->toBe(28920);

    // Idempotent : la recette corrigée n'est plus détectée.
    expect(app(AirbnbNetImportRepairService::class)->repair($this->user->id)['corrected'])->toBe(0);
});

it('reconnaît en doublon, au réimport du même fichier, une recette corrigée comme une recette restée nette', function () {
    legacyNetIncome($this->property, '2026-04-30', 28920, 1080, 'NET0001');
    $csv = "Date,Type,Code de confirmation,Devise,Montant,Frais de service,Revenus bruts,Année des revenus\n"
        . "2026-04-30,Réservation,NET0001,EUR,289.20,10.80,300.00,2026\n";

    expect((new AirbnbImportService())->import(UploadedFile::fake()->createWithContent('t.csv', $csv), $this->property)['imported'])->toBe(0);

    app(AirbnbNetImportRepairService::class)->repair($this->user->id);

    expect((new AirbnbImportService())->import(UploadedFile::fake()->createWithContent('t.csv', $csv), $this->property)['imported'])->toBe(0)
        ->and(Income::count())->toBe(1);
});

// Airbnb arrondit : « Revenus bruts » s'écarte parfois d'un centime ou plus de « Montant » +
// « Frais de service ». La recette réparée porte la somme, le réimport lit la colonne.
it('ne double pas une recette corrigée quand « Revenus bruts » est arrondi autrement', function () {
    legacyNetIncome($this->property, '2026-04-30', 28920, 1080, 'NET0001');
    app(AirbnbNetImportRepairService::class)->repair($this->user->id);

    $csv = "Date,Type,Code de confirmation,Devise,Montant,Frais de service,Revenus bruts,Taxes reversées par Airbnb,Année des revenus\n"
        . "2026-04-30,Réservation,NET0001,EUR,289.20,10.80,300.03,12.00,2026\n";
    $file = UploadedFile::fake()->createWithContent('t.csv', $csv);

    expect((new AirbnbImportService())->import($file, $this->property)['imported'])->toBe(0)
        ->and(Income::count())->toBe(1);
});

// === Commande ===

it('liste les recettes à corriger sans rien écrire par défaut', function () {
    $income = legacyNetIncome($this->property, '2026-04-30', 28920, 1080, 'NET0001');

    $this->artisan('openlmnp:repair-airbnb-net-imports')
        ->expectsOutputToContain('2026 : 1 recette(s), 289,20 € → 300,00 €')
        ->expectsOutputToContain('Relancer avec --fix')
        ->assertSuccessful();

    expect((int) $income->refresh()->amount)->toBe(28920);
});

it('corrige avec --fix, limité au compte visé, sans toucher un exercice clôturé', function () {
    $income = legacyNetIncome($this->property, '2026-04-30', 28920, 1080, 'NET0001');
    $closed = legacyNetIncome($this->property, '2024-09-02', 212080, 7920, 'NET0003');
    FiscalYear::forceCreate(['user_id' => $this->user->id, 'year' => 2024, 'status' => FiscalYear::STATUS_CLOSED]);

    $other = User::factory()->create();
    $untouched = legacyNetIncome(netImportProperty($other), '2026-04-30', 28920, 1080, 'AUTRE1');

    $this->artisan('openlmnp:repair-airbnb-net-imports', ['--fix' => true, '--user' => $this->user->email])
        // Une même ligne de sortie ne satisfait qu'une seule attente du harnais.
        ->expectsOutputToContain('2024 : 1 recette(s), 2 120,80 € → 2 200,00 € (commissions 79,20 €) — clôturé, non modifié')
        ->expectsOutputToContain('2026 : 1 recette(s), 289,20 € → 300,00 € (commissions 10,80 €) — corrigé')
        ->expectsOutputToContain('1 recette(s) corrigée(s)')
        ->assertSuccessful();

    expect((int) $income->refresh()->amount)->toBe(30000)
        ->and((int) $closed->refresh()->amount)->toBe(212080)
        ->and((int) $untouched->refresh()->amount)->toBe(28920);
});

it('dit qu\'il n\'y a rien à corriger sur une instance saine', function () {
    $this->artisan('openlmnp:repair-airbnb-net-imports')
        ->expectsOutputToContain('Aucune recette Airbnb au montant net')
        ->assertSuccessful();
});

// === Encart ===

it('n\'affiche pas l\'encart sans recette concernée', function () {
    $this->actingAs($this->user);

    expect(AirbnbNetImportNotice::canView())->toBeFalse();
});

it('affiche l\'encart par exercice et corrige l\'exercice validé par le loueur', function () {
    $income = legacyNetIncome($this->property, '2026-04-30', 28920, 1080, 'NET0001');
    legacyNetIncome($this->property, '2025-03-28', 144600, 5400, 'NET0002');
    FiscalYear::forceCreate(['user_id' => $this->user->id, 'year' => 2025, 'status' => FiscalYear::STATUS_CLOSED]);

    $this->actingAs($this->user);
    expect(AirbnbNetImportNotice::canView())->toBeTrue();

    Livewire::test(AirbnbNetImportNotice::class)
        ->assertSee('importées sans leur commission')
        ->assertSee('289,20 € enregistrés au lieu de 300,00 €')
        ->assertSee('Corriger 2026')
        ->assertDontSee('Corriger 2025')
        ->assertSee('Cet exercice est clôturé')
        ->assertSee('déclaration rectificative')
        ->call('correct', 2026)
        ->assertNotified();

    expect((int) $income->refresh()->amount)->toBe(30000);
});

it('refuse de corriger un exercice clôturé même appelé directement', function () {
    $closed = legacyNetIncome($this->property, '2025-03-28', 144600, 5400, 'NET0002');
    FiscalYear::forceCreate(['user_id' => $this->user->id, 'year' => 2025, 'status' => FiscalYear::STATUS_CLOSED]);

    Livewire::actingAs($this->user)->test(AirbnbNetImportNotice::class)->call('correct', 2025);

    expect((int) $closed->refresh()->amount)->toBe(144600);
});

it('affiche l\'encart sur le tableau de bord et sur l\'écran des recettes', function () {
    legacyNetIncome($this->property, '2026-04-30', 28920, 1080, 'NET0001');

    $this->actingAs($this->user)->get('/')->assertOk()->assertSee('importées sans leur commission');
    $this->actingAs($this->user)->get('/incomes')->assertOk()->assertSee('importées sans leur commission');
});
