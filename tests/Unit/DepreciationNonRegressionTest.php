<?php

use App\Models\Furniture;
use App\Models\Property;
use App\Models\PropertyWork;
use App\Models\User;
use App\Services\DepreciationService;

/**
 * Valeurs d'or de l'amortissement, capturées le 2026-09-03 sur la v1.1.7 corrigée du
 * prorata (commit `6902ad6f`), AVANT le chantier « saisie manuelle des bases ».
 *
 * Ce chantier bascule la source de vérité du pourcentage vers `base_amount`, migre
 * `percentage` en décimal et remplace le delete/recreate des composants par une
 * synchronisation. Aucun de ces changements ne doit déplacer d'un centime le calcul
 * d'un bien créé normalement : ce fichier est le garde-fou qui le prouve.
 *
 * Le bien de référence exerce délibérément tout ce qui peut diverger :
 *   - quote-part 35/120 sur résidence principale ;
 *   - prorata de première année (mise en location au 15 mars) ;
 *   - travaux ANTÉRIEURS à la mise en location, mis en service à la mise en location ;
 *   - mobilier acheté deux ans après ;
 *   - frais de notaire (25 ans) ;
 *   - une année où une partie des composants est arrivée à terme (2038) ;
 *   - une année où tout est fini (2074, après le rattrapage du gros œuvre en 2073).
 *
 * Si l'un de ces montants change, ce n'est pas au test de s'adapter : c'est qu'un calcul
 * a bougé, et il faut alors une commande de réparation pour les bases déjà en production
 * (règle du projet sur les données dérivées).
 */
beforeEach(function () {
    $this->user = User::factory()->create();
    $this->service = new DepreciationService();

    $this->property = Property::forceCreate([
        'user_id' => $this->user->id,
        'name' => 'Bien de référence',
        'address' => '1 rue Test',
        'city' => 'Paris',
        'postal_code' => '75001',
        'type' => 'apartment',
        'total_area' => 120,
        'rented_area' => 35,
        'acquisition_date' => '2022-06-10',
        'acquisition_price' => 31700000,
        'notary_fees' => 2537000,
        'agency_fees' => 0,
        'market_value' => null,
        'land_percentage' => 17,
        'rental_start_date' => '2023-03-15',
        'rental_type' => 'seasonal',
        'is_primary_residence' => true,
    ]);

    $this->service->generateDefaultComponents($this->property);

    PropertyWork::create([
        'property_id' => $this->property->id,
        'description' => 'Rénovation',
        'work_date' => '2022-09-20',
        'amount' => 1837500,
        'tva_rate' => 20,
        'duration_years' => 10,
        'is_dedicated' => false,
    ]);

    Furniture::create([
        'property_id' => $this->property->id,
        'description' => 'Mobilier',
        'purchase_date' => '2024-05-02',
        'amount' => 428000,
        'tva_rate' => 20,
        'duration_years' => 5,
        'is_dedicated' => true,
    ]);
});

it('keeps the depreciable base and the generated components unchanged', function () {
    expect($this->property->depreciable_base)->toBe('7674041');

    $components = $this->property->components;

    expect($components->pluck('base_amount')->all())
        ->toBe([3837020, 767404, 767404, 383702, 1151106, 767404])
        ->and($components->pluck('annual_depreciation')->all())
        ->toBe([76740, 30696, 30696, 25580, 76740, 51160]);
});

it('keeps every yearly depreciation unchanged', function (int $year, array $expected) {
    $result = $this->service->calculateAnnualDepreciation($this->property->fresh(), $year);

    expect([
        $result['building'],
        $result['works'],
        $result['furniture'],
        $result['notary'],
        $result['total'],
    ])->toBe($expected);
})->with([
    // ⚠️ COLONNE « TRAVAUX » RÉVISÉE LE 2026-09-10, et c'est le témoin lui-même qui a
    // dénoncé le défaut. Les valeurs capturées le 2026-09-03 portaient la quote-part DEUX
    // fois sur les travaux : `PropertyWork::expectedAnnualDepreciation()` l'applique à
    // l'assiette et fige le résultat en base, puis `DepreciationService` la reposait à la
    // lecture. La preuve tient dans l'ancienne valeur : 15 631 = 53 593 × 35/120.
    //
    // Le bien de référence est le seul du dépôt à réunir les deux conditions nécessaires —
    // un actif NON dédié et une quote-part différente de 1. Partout ailleurs `q² = q`, et
    // le défaut est rigoureusement invisible.
    //
    // Les colonnes bâti, mobilier et notaire ne bougent pas d'un centime : le mobilier de
    // ce bien est dédié, et les composants n'ont jamais subi la double application.
    //
    // ⚠️ Aucune commande de réparation n'est nécessaire sur `annual_depreciation` : la
    // valeur STOCKÉE était juste, seule sa relecture était fausse. En revanche les totaux
    // figés dans `fiscal_years` d'un exercice clôturé portant un actif non dédié sont, eux,
    // sous-évalués — c'est « Recalculer la chaîne » qui les reprend.
    //
    // ⚠️ RÉVISÉ LE 2026-10-16 : RATTRAPAGE DE FIN DE PLAN (ticket Zammad #30065). Un plan
    // qui ne démarre pas un 1er janvier dure un exercice de plus, qui reçoit la part rognée
    // la première année. Les valeurs d'avant figeaient l'arrêt anticipé. Chaque écart se
    // recalcule à la main, mise en location au 15 mars = 292 jours sur 365, reliquat 73/365 :
    //   - 2029, mobilier (2024-05-02, 5 ans) : 85 600 − 57 066 = 28 534 ;
    //   - 2038, composants de 15 ans (25 580 + 76 740 + 51 160) × 73/365 = 30 696 ;
    //   - 2073, gros œuvre (50 ans) : 76 740 × 73/365 = 15 348.
    // Les années intermédiaires ne bougent pas d'un centime.
    //
    // ⚠️ RÉVISÉ LE 2026-10-30 : RIEN NE S'AMORTIT AVANT LA MISE EN LOCATION. Les travaux de
    // ce bien (20/09/2022) précèdent sa mise en location (15/03/2023). Les valeurs d'avant
    // les amortissaient dès 2022 — 15 123 €, une dotation sans activité ni exercice au réel —
    // puis à annuité pleine en 2023. Or un actif acquis avant le début de l'activité n'est
    // mis en service qu'avec elle : le plan des travaux part du 15 mars 2023, comme celui
    // du bâti (`DepreciationService::planStart()`). D'où, recalculé à la main :
    //   - 2022 : 0 ;
    //   - 2023 : 53 593 × 292/365 = 42 874 (au lieu de 53 593) ;
    //   - 2033 : exercice de rattrapage des travaux, 53 593 − 42 874 = 10 719.
    // Effet sur les dossiers existants : seuls ceux qui portent un actif daté AVANT la mise
    // en location bougent (première année proratisée, plan décalé d'autant) ; leurs exercices
    // déjà clôturés se reprennent par « Recalculer la chaîne ».
    //
    // année      bâti       travaux    mobilier  notaire   total
    'travaux avant la mise en location : rien' => [2022, ['0', '0', '0', '0', '0']],
    // Trois valeurs recalées le 2026-11-27 (OpenProject n° 2945) : le prorata de première année
    // est arrondi au centime au lieu d'être tronqué, d'où +1 ou +2 c la première année et -1 c
    // au rattrapage, le cumul restant identique. Réparation des exercices en brouillon déjà en
    // base : `openlmnp:repair-orphan-fiscal-years --fix` (les clôturés restent en l'état).
    'première année, au prorata'               => [2023, ['233290', '42874', '0', '23678', '299842']],
    'première année pleine, avec mobilier'     => [2024, ['291612', '53593', '57067', '29598', '431870']],
    'rattrapage du mobilier'                   => [2029, ['291612', '53593', '28533', '29598', '403336']],
    'mobilier arrivé à terme'                  => [2030, ['291612', '53593', '0', '29598', '374803']],
    'rattrapage des travaux'                   => [2033, ['291612', '10719', '0', '29598', '331929']],
    'rattrapage des composants de 15 ans'      => [2038, ['168828', '0', '0', '29598', '198426']],
    'rattrapage du gros œuvre'                 => [2073, ['15348', '0', '0', '0', '15348']],
    'plan entièrement amorti'                  => [2074, ['0', '0', '0', '0', '0']],
]);

it('sums the component details to the building total', function () {
    $result = $this->service->calculateAnnualDepreciation($this->property->fresh(), 2024);

    $building = collect($result['details'])
        ->where('type', 'building')
        ->reduce(fn ($carry, $line) => bcadd($carry, $line['amount'], 0), '0');

    expect($building)->toBe($result['building']);
});
