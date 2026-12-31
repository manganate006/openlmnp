<?php

namespace App\Services;

use App\Models\Furniture;
use App\Models\Property;
use App\Models\PropertyComponent;
use App\Models\PropertyWork;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Service de calcul des amortissements LMNP.
 *
 * Tous les montants sont en centimes (entiers).
 * Tous les calculs utilisent bcmath pour la précision.
 */
class DepreciationService
{
    /**
     * Composants par défaut avec pourcentage et durée.
     */
    public const DEFAULT_COMPONENTS = [
        ['name' => 'Gros œuvre',                'percentage' => 50, 'duration_years' => 50, 'sort_order' => 1],
        ['name' => 'Toiture',                   'percentage' => 10, 'duration_years' => 25, 'sort_order' => 2],
        ['name' => 'Installations électriques', 'percentage' => 10, 'duration_years' => 25, 'sort_order' => 3],
        ['name' => 'Étanchéité',                'percentage' =>  5, 'duration_years' => 15, 'sort_order' => 4],
        ['name' => 'Agencements intérieurs',    'percentage' => 15, 'duration_years' => 15, 'sort_order' => 5],
        ['name' => 'Plomberie / sanitaire',     'percentage' => 10, 'duration_years' => 15, 'sort_order' => 6],
    ];

    /**
     * Composants optionnels (maison individuelle).
     * Sources : BOFiP BOI-ANNX-000115, pratique experts-comptables LMNP.
     */
    public const OPTIONAL_COMPONENTS = [
        ['name' => 'Piscine',                      'percentage' =>  7, 'duration_years' => 15, 'sort_order' => 7],
        ['name' => 'Climatisation / chauffage',     'percentage' =>  5, 'duration_years' => 20, 'sort_order' => 8],
        ['name' => 'Cuisine équipée',               'percentage' =>  5, 'duration_years' => 10, 'sort_order' => 9],
        ['name' => 'VRD (voirie, réseaux)',          'percentage' =>  3, 'duration_years' => 15, 'sort_order' => 10],
        ['name' => 'Aménagements extérieurs',        'percentage' =>  5, 'duration_years' => 15, 'sort_order' => 11],
    ];

    /**
     * Catalogue complet : standards + optionnels.
     */
    public const FULL_CATALOG = [
        ['name' => 'Gros œuvre',                'percentage' => 50, 'duration_years' => 50, 'sort_order' => 1,  'optional' => false],
        ['name' => 'Toiture',                   'percentage' => 10, 'duration_years' => 25, 'sort_order' => 2,  'optional' => false],
        ['name' => 'Installations électriques', 'percentage' => 10, 'duration_years' => 25, 'sort_order' => 3,  'optional' => false],
        ['name' => 'Étanchéité',                'percentage' =>  5, 'duration_years' => 15, 'sort_order' => 4,  'optional' => false],
        ['name' => 'Agencements intérieurs',    'percentage' => 15, 'duration_years' => 15, 'sort_order' => 5,  'optional' => false],
        ['name' => 'Plomberie / sanitaire',     'percentage' => 10, 'duration_years' => 15, 'sort_order' => 6,  'optional' => false],
        ['name' => 'Piscine',                   'percentage' =>  7, 'duration_years' => 15, 'sort_order' => 7,  'optional' => true],
        ['name' => 'Climatisation / chauffage',  'percentage' =>  5, 'duration_years' => 20, 'sort_order' => 8, 'optional' => true],
        ['name' => 'Cuisine équipée',            'percentage' =>  5, 'duration_years' => 10, 'sort_order' => 9, 'optional' => true],
        ['name' => 'VRD (voirie, réseaux)',       'percentage' =>  3, 'duration_years' => 15, 'sort_order' => 10, 'optional' => true],
        ['name' => 'Aménagements extérieurs',     'percentage' =>  5, 'duration_years' => 15, 'sort_order' => 11, 'optional' => true],
    ];

    /** Nombre de décimales retenues pour un pourcentage de ventilation. */
    public const PERCENTAGE_SCALE = 4;

    /**
     * Au-delà de ce rapport, un écart entre la base stockée et la base théorique ne peut
     * pas résulter d'un ajustement humain : c'est une corruption (double conversion ×100).
     */
    public const CORRUPTION_FACTOR = 10;

    // -------------------------------------------------------------------------
    // Formules de base — écrites ICI et nulle part ailleurs
    //
    // Elles l'étaient à cinq endroits (ce service, DepreciationEditor,
    // RepairComponentsCommand, DemoDataService, et une copie morte du modèle), ce qui
    // avait déjà laissé diverger les arrondis.
    // -------------------------------------------------------------------------

    /** Part de la base amortissable revenant à un pourcentage donné, en centimes. */
    public static function baseFromPercentage(string $depreciableBaseCents, string $percentage): string
    {
        return bcmul($depreciableBaseCents, bcdiv($percentage, '100', 10), 0);
    }

    /**
     * Dotation annuelle linéaire, en centimes.
     *
     * ⚠️ Tronque, et doit continuer à tronquer : passer à l'arrondi décalerait d'un
     * centime toutes les dotations déjà enregistrées en production.
     */
    public static function annualFromBase(string $baseCents, int $durationYears): string
    {
        return $durationYears > 0 ? bcdiv($baseCents, (string) $durationYears, 0) : '0';
    }

    /**
     * Pourcentage qu'une base représente — valeur d'AFFICHAGE, jamais une entrée de calcul.
     *
     * Arrondi et non tronqué : `bcdiv` seul rendait 9,9999 % pour une part qui vaut
     * très exactement 10 %, ce qui donne l'air d'un bug dans les sorties du serveur MCP.
     */
    public static function percentageFromBase(string $depreciableBaseCents, string $baseCents): string
    {
        if (bccomp($depreciableBaseCents, '0', 0) <= 0) {
            return '0';
        }

        $scale = self::PERCENTAGE_SCALE;
        $raw = bcdiv(bcmul($baseCents, '100', $scale + 2), $depreciableBaseCents, $scale + 2);
        $half = bcdiv('5', bcpow('10', (string) ($scale + 1)), $scale + 2);

        return bcadd($raw, bccomp($raw, '0', $scale + 2) >= 0 ? $half : "-{$half}", $scale);
    }

    /**
     * Un écart d'au moins un facteur 10, dans un sens ou dans l'autre, ne peut pas
     * résulter d'un ajustement manuel raisonnable.
     */
    public static function looksCorrupted(int $stored, int $expected): bool
    {
        if ($expected === 0) {
            return $stored !== 0;
        }

        if ($stored === 0) {
            return true;
        }

        $ratio = $stored / $expected;

        return $ratio >= self::CORRUPTION_FACTOR || $ratio <= 1 / self::CORRUPTION_FACTOR;
    }

    /**
     * Décide, pour un bien existant, quels composants portaient déjà une base réglée
     * à la main — avant que `base_source` n'existe.
     *
     * La règle n'est pas inventée : c'est celle qu'`openlmnp:repair-components`
     * appliquait déjà. Un écart d'un facteur ≥ 10 est une corruption (elle restera
     * réparable) ; en dessous, la commande refusait déjà de corriger d'office, donc
     * l'écart était réputé volontaire.
     *
     * @return array<int, string> id du composant => base_source
     */
    public static function classifyLegacyBaseSource(Property $property): array
    {
        $base = $property->depreciable_base;
        $classification = [];

        foreach ($property->components as $component) {
            $expected = (int) self::baseFromPercentage($base, (string) $component->percentage);
            $stored = (int) $component->base_amount;

            $deliberate = $stored !== $expected && ! self::looksCorrupted($stored, $expected);

            $classification[$component->id] = $deliberate
                ? PropertyComponent::BASE_SOURCE_MANUAL
                : PropertyComponent::BASE_SOURCE_PERCENTAGE;
        }

        return $classification;
    }

    /**
     * Génère les composants d'amortissement par défaut pour un bien.
     */
    public function generateDefaultComponents(Property $property): void
    {
        $depreciableBase = $property->depreciable_base;

        foreach (self::DEFAULT_COMPONENTS as $comp) {
            $baseAmount = self::baseFromPercentage($depreciableBase, (string) $comp['percentage']);

            PropertyComponent::create([
                'property_id'         => $property->id,
                'name'                => $comp['name'],
                'percentage'          => $comp['percentage'],
                'duration_years'      => $comp['duration_years'],
                'base_amount'         => (int) $baseAmount,
                'annual_depreciation' => (int) self::annualFromBase($baseAmount, $comp['duration_years']),
                'base_source'         => PropertyComponent::BASE_SOURCE_PERCENTAGE,
                'cerfa_category'      => PropertyComponent::cerfaCategoryForName($comp['name']),
                'sort_order'          => $comp['sort_order'],
            ]);
        }
    }

    /**
     * Enregistre la ventilation d'un bien, en METTANT À JOUR les composants existants.
     *
     * Remplace le `delete()` + `create()` qui régnait jusqu'au 2026-09-03 : celui-ci
     * changeait tous les identifiants à chaque enregistrement et effaçait toute donnée
     * qu'une autre fonctionnalité aurait posée sur la ligne. L'appariement se fait par
     * `id`, plus par nom — deux composants homonymes ne se marchent donc plus dessus.
     *
     * Sur-ventiler est refusé (transaction annulée, rien n'est écrit). Sous-ventiler est
     * ACCEPTÉ et signalé par `remainder` : un comptable peut légitimement n'avoir ventilé
     * qu'une partie de la base, et l'interdire reproduirait l'impasse de l'issue #8.
     *
     * @param  list<array{
     *     id?: int|null, name: string, duration_years: int, sort_order: int,
     *     base_source?: string, percentage?: float|string|null,
     *     base_amount?: int|null, annual_depreciation?: int|null,
     *     cerfa_category?: string|null, depreciation_start_date?: string|null,
     *     opening_accumulated_depreciation?: int|null, opening_accumulated_year?: int|null
     * }>  $lines
     * @return array{written: int, deleted: int, remainder: string}
     *
     * @param  bool  $refuseOverAllocation  Refuser d'écrire une ventilation qui dépasse la
     *   base. VRAI pour toute soumission de l'utilisateur — c'est la garde de l'éditeur.
     *   FAUX pour le seul recalage automatique (`resyncToBase`), où la base vient de changer
     *   sous des composants qui n'ont rien demandé : un pourcentage doit suivre son assiette,
     *   et le débordement résiduel est signalé ailleurs plutôt qu'écrit à moitié.
     *
     * @throws \RuntimeException si la ventilation dépasse la base amortissable
     *   et que `$refuseOverAllocation` est vrai
     */
    /**
     * Recale les composants ventilés EN POURCENTAGE sur la base amortissable courante.
     *
     * Un pourcentage n'a de sens que s'il suit son assiette. Or `base_amount` est la source
     * de vérité depuis la 1.2.0 (nécessaire pour recopier le plan d'un comptable au centime),
     * et rien ne la recalculait quand la base changeait : baisser la valeur du bien ou monter
     * la part du terrain rétrécissait la base en laissant les composants à leur ancien
     * montant. L'utilisateur ne l'apprenait qu'en générant sa liasse, par le contrôle
     * d'immobilisations de la 1.6.0 — signalé par cocool97 (issue #11), 4 335 € d'écart pour
     * une valeur passée de 103 500 € à 98 400 €, ses trois composants restant à 60/20/20
     * d'une base disparue.
     *
     * Les bases `manual` ne sont JAMAIS touchées : elles sont un choix explicite.
     *
     * @return int nombre de composants recalculés (0 si rien à faire ou si le recalage est
     *             impossible sans écraser une saisie manuelle)
     */
    public function resyncPercentageComponents(Property $property): int
    {
        return $this->resyncToBase($property, includeManual: false);
    }

    /**
     * Recale TOUS les composants sur la base courante, bases saisies à la main comprises.
     *
     * Réservé à une action explicite de l'utilisateur : réécrire une base `manual` est
     * exactement ce que `base_source` sert à empêcher, et ce n'est légitime que si quelqu'un
     * l'a demandé en connaissance de cause. C'est ce que fait le bouton « Recaler sur la base
     * actuelle » de l'éditeur d'amortissements — pendant in-app de
     * `openlmnp:repair-components --fix --all`, pour les instances sans accès console.
     *
     * @return int nombre de composants réécrits
     */
    public function realignAllToBase(Property $property): int
    {
        return $this->resyncToBase($property, includeManual: true);
    }

    /**
     * Écart entre ce qui est ventilé et la base amortissable courante, en centimes.
     *
     * Positif = les composants DÉPASSENT la base (état incohérent, l'enregistrement de
     * l'éditeur serait refusé). Négatif ou nul = sous-ventilation, légitime.
     */
    public function overAllocation(Property $property): int
    {
        $alloue = (int) $property->components()->sum('base_amount');

        return $alloue - (int) $property->depreciable_base;
    }

    private function resyncToBase(Property $property, bool $includeManual): int
    {
        $components = $property->components()->orderBy('sort_order')->get();

        $aRecaler = $includeManual
            ? $components
            : $components->filter(
                fn (PropertyComponent $c) => $c->base_source === PropertyComponent::BASE_SOURCE_PERCENTAGE
            );

        if ($aRecaler->isEmpty()) {
            return 0;
        }

        $lines = $components->map(fn (PropertyComponent $c) => [
            'id'             => $c->id,
            'name'           => $c->name,
            'duration_years' => (int) $c->duration_years,
            'sort_order'     => (int) $c->sort_order,
            // Forcer `percentage` fait recalculer la base depuis le pourcentage, y compris
            // pour une ligne marquée `manual` : c'est précisément ce que l'utilisateur demande.
            'base_source'    => $includeManual
                ? PropertyComponent::BASE_SOURCE_PERCENTAGE
                : $c->base_source,
            'percentage'     => $c->percentage,
            'base_amount'    => (int) $c->base_amount,
        ])->all();

        // ⚠️ `refuseOverAllocation: false` — et c'est le cœur du correctif.
        //
        // Le refus de `syncComponents()` protège une SOUMISSION de l'utilisateur depuis
        // l'éditeur : on ne le laisse pas répartir plus qu'il n'y a à répartir. Mais ici
        // personne ne soumet rien — la base vient de changer, et un composant ventilé en
        // pourcentage DOIT suivre son assiette, c'est tout ce qu'un pourcentage veut dire.
        //
        // La première version abandonnait tout le recalage dès que le total débordait, en
        // prétendant que « les seules bases manuelles dépassent l'assiette ». Mesuré en
        // production le 2026-09-06, c'est faux : un montant saisi de 61 000 € tenait
        // largement dans une base de 99 167 €, et pourtant AUCUN des cinq composants en
        // pourcentage n'a suivi — ils sont restés calculés sur une base de 123 958 € qui
        // n'existait plus. C'est la COMBINAISON qui débordait, pas la saisie seule.
        //
        // Conséquence visible de cet abandon : l'écran affichait deux chiffres
        // contradictoires. `baseCentsOf()` (Alpine) dérive une base en pourcentage de la
        // base COURANTE, tandis qu'`overAllocation()` somme les valeurs STOCKÉES — les deux
        // ne peuvent diverger que si une base stockée est périmée. Recaler systématiquement
        // les fait retomber d'accord par construction.
        //
        // Le débordement dû aux montants saisis subsiste, et c'est légitime : il est signalé
        // au bon endroit, sur la fiche du bien au moment du changement de prix, puis par le
        // bandeau de l'éditeur et le contrôle de la liasse.
        $this->syncComponents($property, $lines, refuseOverAllocation: false);

        return $aRecaler->count();
    }

    public function syncComponents(
        Property $property,
        array $lines,
        bool $refuseOverAllocation = true,
    ): array {
        $depreciableBase = $property->depreciable_base;
        $resolved = [];

        foreach ($lines as $line) {
            $source = $line['base_source'] ?? PropertyComponent::BASE_SOURCE_PERCENTAGE;

            $baseAmount = $source === PropertyComponent::BASE_SOURCE_MANUAL
                ? (string) max(0, (int) ($line['base_amount'] ?? 0))
                : self::baseFromPercentage($depreciableBase, (string) ($line['percentage'] ?? 0));

            $resolved[] = [
                'id'                  => $line['id'] ?? null,
                'name'                => $line['name'],
                'duration_years'      => max(0, (int) $line['duration_years']),
                'sort_order'          => (int) ($line['sort_order'] ?? 0),
                'base_source'         => $source,
                'base_amount'         => $baseAmount,
                'annual_depreciation' => $line['annual_depreciation'] ?? null,
                // Quatre colonnes optionnelles : absentes du tableau, elles ne touchent
                // pas la valeur en base. C'est ce qui permet aux curseurs de continuer
                // à n'envoyer que la ventilation sans effacer une reprise d'antériorité.
                'cerfa_category'          => $line['cerfa_category'] ?? null,
                'depreciation_start_date' => $line['depreciation_start_date'] ?? null,
                'opening_accumulated_depreciation' => $line['opening_accumulated_depreciation'] ?? null,
                'opening_accumulated_year' => $line['opening_accumulated_year'] ?? null,
            ];
        }

        $allocated = array_reduce($resolved, fn ($carry, $l) => bcadd($carry, $l['base_amount'], 0), '0');

        if ($refuseOverAllocation && bccomp($allocated, $depreciableBase, 0) > 0) {
            // Centimes affichés dès que l'un des deux montants en porte : arrondis à l'euro,
            // deux montants distants de quelques centimes s'affichaient identiques.
            $decimals = ((int) $allocated % 100 === 0 && (int) $depreciableBase % 100 === 0) ? 0 : 2;

            throw new \RuntimeException(sprintf(
                'La ventilation dépasse la base amortissable : %s € répartis pour %s € disponibles.',
                number_format((int) $allocated / 100, $decimals, ',', ' '),
                number_format((int) $depreciableBase / 100, $decimals, ',', ' '),
            ));
        }

        $resolved = $this->absorbTruncationDust($resolved, $depreciableBase, $allocated);
        $allocated = array_reduce($resolved, fn ($carry, $l) => bcadd($carry, $l['base_amount'], 0), '0');

        return DB::transaction(function () use ($property, $resolved, $depreciableBase, $allocated) {
            $keptIds = [];

            foreach ($resolved as $line) {
                $attributes = [
                    'name'           => $line['name'],
                    'percentage'     => (float) self::percentageFromBase($depreciableBase, $line['base_amount']),
                    'duration_years' => $line['duration_years'],
                    'base_amount'    => (int) $line['base_amount'],
                    'base_source'    => $line['base_source'],
                    'sort_order'     => $line['sort_order'],
                ];

                // En mode manuel seulement, une dotation explicite l'emporte sur le calcul :
                // l'arrondi du cabinet précédent n'est pas forcément le nôtre.
                if ($line['base_source'] === PropertyComponent::BASE_SOURCE_MANUAL
                    && $line['annual_depreciation'] !== null) {
                    $attributes['annual_depreciation'] = (int) $line['annual_depreciation'];
                } else {
                    $attributes['annual_depreciation'] = (int) self::annualFromBase(
                        $line['base_amount'],
                        $line['duration_years'],
                    );
                }

                if (array_key_exists((string) $line['cerfa_category'], PropertyComponent::cerfaCategoryLabels())) {
                    $attributes['cerfa_category'] = $line['cerfa_category'];
                }

                if ($line['depreciation_start_date'] !== null) {
                    $attributes['depreciation_start_date'] = $line['depreciation_start_date'] ?: null;
                }

                if ($line['opening_accumulated_depreciation'] !== null) {
                    $attributes['opening_accumulated_depreciation'] =
                        max(0, (int) $line['opening_accumulated_depreciation']);
                }

                // ⚠️ `0` vaut « pas de borne » et remet la colonne à `null` : l'utilisateur
                // qui vide le champ doit pouvoir revenir au rejeu complet, sinon un zéro
                // écrit tel quel ferait démarrer tous les rejeux en l'an 1.
                if ($line['opening_accumulated_year'] !== null) {
                    $year = (int) $line['opening_accumulated_year'];
                    $attributes['opening_accumulated_year'] = $year > 0 ? $year : null;
                }

                $component = $line['id']
                    ? $property->components()->whereKey($line['id'])->first()
                    : null;

                if ($component) {
                    $component->forceFill($attributes)->save();
                } else {
                    $component = $property->components()->create($attributes);
                }

                $keptIds[] = $component->id;
            }

            $deleted = $property->components()->whereNotIn('id', $keptIds ?: [0])->delete();

            return [
                'written'   => count($keptIds),
                'deleted'   => $deleted,
                'remainder' => bcsub($depreciableBase, $allocated, 0),
            ];
        });
    }

    /**
     * Une ligne compte-t-elle comme « ventilée » ?
     *
     * Prédicat unique de la règle de troncature : il sert à `absorbTruncationDust()`, qui
     * travaille sur des lignes en cours d'écriture, ET à `truncationTolerance()`, qui
     * travaille sur les composants persistés. Deux entrées, une seule définition — sinon
     * le contrôle de la liasse et l'éditeur d'amortissements finiraient par diverger sur
     * ce qui est de la poussière d'arrondi.
     */
    public static function isVentilated(?string $baseSource, int|string|null $baseAmount): bool
    {
        return $baseSource === PropertyComponent::BASE_SOURCE_PERCENTAGE
            && bccomp((string) ($baseAmount ?? '0'), '0', 0) > 0;
    }

    /**
     * Tolérance d'arrondi d'un bien, en centimes.
     *
     * `baseFromPercentage()` tronque chaque part séparément : une ventilation à 100 % peut
     * donc laisser jusqu'à un centime par ligne ventilée. Au-delà, ce n'est plus de la
     * poussière mais une sous-ventilation voulue.
     *
     * ⚠️ `generateDefaultComponents()` **n'appelle pas** `absorbTruncationDust()` : un bien
     * fraîchement créé porte réellement ces quelques centimes. Tout contrôle qui compare la
     * base amortissable à la somme des composants doit donc passer par cette tolérance,
     * sans quoi il signale un défaut sur un bien intact.
     */
    public function truncationTolerance(Property $property): int
    {
        return $property->components
            ->filter(fn (PropertyComponent $c) => self::isVentilated($c->base_source, $c->base_amount))
            ->count();
    }

    /**
     * Réaffecte les quelques centimes perdus par la troncature de `baseFromPercentage()`.
     *
     * Une ventilation à 100 % ne retombe pas exactement sur la base : chaque part est
     * tronquée séparément. Ces centimes-là sont de la poussière d'arrondi et reviennent
     * à la plus grosse ligne ventilée.
     *
     * En revanche, dès que le reliquat dépasse le nombre de lignes ventilées, ce n'est
     * plus de la poussière : c'est une sous-ventilation voulue par l'utilisateur, et la
     * maquiller serait lui mentir.
     *
     * @param  list<array<string, mixed>>  $resolved
     * @return list<array<string, mixed>>
     */
    private function absorbTruncationDust(array $resolved, string $depreciableBase, string $allocated): array
    {
        $remainder = bcsub($depreciableBase, $allocated, 0);

        if (bccomp($remainder, '0', 0) <= 0) {
            return $resolved;
        }

        $ventilated = array_keys(array_filter(
            $resolved,
            fn ($l) => self::isVentilated($l['base_source'], $l['base_amount']),
        ));

        if ($ventilated === [] || bccomp($remainder, (string) count($ventilated), 0) > 0) {
            return $resolved;
        }

        $largest = $ventilated[0];
        foreach ($ventilated as $index) {
            if (bccomp($resolved[$index]['base_amount'], $resolved[$largest]['base_amount'], 0) > 0) {
                $largest = $index;
            }
        }

        $resolved[$largest]['base_amount'] = bcadd($resolved[$largest]['base_amount'], $remainder, 0);

        return $resolved;
    }

    /**
     * Calcule l'amortissement annuel total d'un bien pour une année donnée.
     *
     * Inclut : composants immeuble + travaux + mobilier
     * Applique le prorata temporis pour la 1ère année.
     *
     * @return array{
     *     building: string,
     *     works: string,
     *     furniture: string,
     *     total: string,
     *     details: array
     * }
     */
    public function calculateAnnualDepreciation(Property $property, int $year): array
    {
        // ⚠️ Une année antérieure au réel ne déduit RIEN : ses annuités sont réputées
        // pratiquées (voir `isDeductibleYear()`). Elles comptent dans le cumul, que
        // `depreciationDetailForYear()` rejoue sur le plan, jamais ici.
        $deductible = $this->isDeductibleYear($property, $year);

        // Amortissement immeuble (composants)
        $buildingTotal = '0';
        $details = [];

        foreach ($property->components as $component) {
            $annual = $deductible ? $this->calculateComponentForYear($component, $property, $year) : '0';
            $buildingTotal = bcadd($buildingTotal, $annual, 0);
            $details[] = [
                'type'   => 'building',
                'name'   => $component->name,
                'amount' => $annual,
                'cerfa_category' => $component->cerfaCategory(),
            ];
        }

        // Amortissement travaux
        $worksTotal = '0';
        foreach ($property->works as $work) {
            $annual = $deductible ? $this->calculateWorkForYear($work, $property, $year) : '0';
            $worksTotal = bcadd($worksTotal, $annual, 0);
            $details[] = [
                'type'   => 'work',
                'name'   => $work->description,
                'amount' => $annual,
            ];
        }

        // Amortissement mobilier
        $furnitureTotal = '0';
        foreach ($property->furniture as $item) {
            $annual = $deductible ? $this->calculateFurnitureForYear($item, $property, $year) : '0';
            $furnitureTotal = bcadd($furnitureTotal, $annual, 0);
            $details[] = [
                'type'   => 'furniture',
                'name'   => $item->description,
                'amount' => $annual,
            ];
        }

        // Amortissement frais de notaire et honoraires agence (25 ans, quote-part toujours appliquée)
        $notaryTotal = '0';
        foreach (['notary_fees' => 'Frais de notaire', 'agency_fees' => 'Honoraires agence'] as $field => $label) {
            if ($deductible && $property->$field > 0) {
                $annual = $this->calculateAcquisitionFeesForYear($property, $field, $year);
                if (bccomp($annual, '0', 0) > 0) {
                    $notaryTotal = bcadd($notaryTotal, $annual, 0);
                    $details[] = [
                        'type'   => 'notary',
                        'name'   => $label,
                        'amount' => $annual,
                    ];
                }
            }
        }

        $total = bcadd(bcadd(bcadd($buildingTotal, $worksTotal, 0), $furnitureTotal, 0), $notaryTotal, 0);

        return [
            'building'  => $buildingTotal,
            'works'     => $worksTotal,
            'furniture' => $furnitureTotal,
            'notary'    => $notaryTotal,
            'total'     => $total,
            'details'   => $details,
        ];
    }

    /**
     * Détaille, actif par actif, l'assiette brute, la dotation de l'exercice et le
     * cumul des amortissements à sa clôture. C'est ce qui alimente le tableau 2033-C.
     *
     * ⚠️ Les dotations proviennent des MÊMES méthodes que `calculateAnnualDepreciation()`,
     * qui alimente la ligne 254 du 2033-B. C'est ce qui rend l'égalité 572 = 254 vraie par
     * construction, et non plus par coïncidence : jusqu'au 2026-09-03 le 2033-C sommait les
     * `annual_depreciation` BRUTS — sans prorata, sans fin de plan, et sans aucune ligne
     * pour les frais d'acquisition — si bien que la liasse imprimait « ⚠ Écart » dès qu'un
     * bien portait des frais de notaire ou entamait sa première année.
     *
     * Le cumul est un vrai rejeu année par année, et non l'ancien `dotation × années`, qui
     * ignorait le prorata de première année comme les plans arrivés à terme.
     *
     * ⚠️ Avant le début du réel, `annual` vaut 0 mais `cumul` court : ce sont les
     * amortissements réputés pratiqués des années au micro-BIC (`isDeductibleYear()`). Au
     * premier exercice au réel, ils forment le cumul de début du 2033-C.
     *
     * ⚠️ `opening_accumulated_depreciation` s'ajoute au CUMUL, et à lui seul. C'est le
     * stock d'amortissements déjà pratiqué par le cabinet précédent sur des exercices que
     * l'application ne tient pas : le compter aussi dans `annual` doublerait la charge de
     * l'exercice — et ce serait invisible, l'égalité 572 = 254 restant vraie des deux côtés.
     *
     * ⚠️ `cerfa_category` accompagne chaque ligne pour que `TaxReturnService::compute2033C()`
     * n'ait plus à deviner la ligne Cerfa depuis le NOM du composant.
     *
     * ⚠️ `in_service` (Y-m-d) est la date de mise en service de l'actif, c'est-à-dire
     * l'année où commence le rejeu du cumul ci-dessous : `planStart()`, jamais antérieure
     * à la première mise en location du bien. Le 2033-C s'en sert pour séparer la valeur
     * brute au DÉBUT de l'exercice des AUGMENTATIONS de l'exercice. Une date prise
     * ailleurs que là où démarre le cumul ferait diverger les deux colonnes du tableau.
     *
     * ⚠️ Seuls les actifs EN SERVICE à la clôture de l'exercice (31 décembre) sont rendus.
     * Jusqu'au 2026-10-29 (OpenProject n° 2362), tout ce qui était saisi sur le bien
     * remontait, quelle que soit sa date : un meuble acheté en N+1 entrait dans la valeur
     * brute de la liasse N si on la régénérait après l'avoir saisi (dotation nulle, mais
     * cases 028/044 du 2033-A, colonnes du 2033-C et annexe gonflées). Le filtre vit ICI
     * parce que tous les consommateurs (2033-A, 2033-C, annexe, contrôle de reprise, rapport
     * de diagnostic, récapitulatif de l'assistant de reprise) parlent du bilan d'un exercice.
     * La dotation n'en est pas affectée : celle d'un actif futur était déjà nulle.
     *
     * Deux niveaux de filtre :
     *   - le BIEN d'abord : loué après la clôture (`isInServiceForYear()`), il ne porte
     *     aucune immobilisation, ni composant, ni frais d'acquisition, ni meuble ;
     *   - puis chaque travail et chaque meuble, sur sa propre date. Les composants de
     *     l'immeuble, eux, suivent le bien et non leur `depreciation_start_date` : leur
     *     base est comprise dans la valeur de référence que le 2033-A porte en 028 dès la
     *     mise en location ; les retirer du seul 2033-C ferait diverger 044 et 496.
     *
     * `duration` (années) accompagne la date pour que l'annexe permette de refaire la
     * dotation à la main (issue #13) ; elle ne sert à aucun calcul.
     *
     * @return list<array{type: string, name: string, base: string, annual: string, cumul: string, cerfa_category: string, in_service: string, duration: int}>
     */
    public function depreciationDetailForYear(Property $property, int $year): array
    {
        if (! $this->isInServiceForYear($property, $year)) {
            return [];
        }

        $closing = sprintf('%04d-12-31', $year);
        $lines = [];

        // Dotation de l'exercice : nulle avant le réel (années réputées pratiquées). Le
        // cumul, lui, rejoue le PLAN — annuités réputées pratiquées comprises.
        $deductible = $this->isDeductibleYear($property, $year);

        foreach ($property->components as $component) {
            $start = $this->planStart($component, $property);

            $lines[] = [
                'type'   => 'building',
                'name'   => $component->name,
                'base'   => (string) $component->base_amount,
                'annual' => $deductible ? $this->calculateComponentForYear($component, $property, $year) : '0',
                'cumul'  => $this->withOpening($component->opening_accumulated_depreciation, $this->replay(
                    fn (int $y) => $this->calculateComponentForYear($component, $property, $y),
                    $this->replayFrom($component->opening_accumulated_year, (int) $start->format('Y')),
                    $year,
                )),
                'cerfa_category' => $component->cerfaCategory(),
                'in_service' => $start->format('Y-m-d'),
                'duration' => (int) $component->duration_years,
            ];
        }

        foreach ($property->works as $work) {
            $start = $this->planStart($work, $property);

            if ($start->format('Y-m-d') > $closing) {
                continue;
            }

            $lines[] = [
                'type'   => 'work',
                'name'   => $work->description,
                'base'   => $this->grossAmount($this->amortizableAmount($work, $property), $work->is_dedicated, $property),
                'annual' => $deductible ? $this->calculateWorkForYear($work, $property, $year) : '0',
                'cumul'  => $this->withOpening($work->opening_accumulated_depreciation, $this->replay(
                    fn (int $y) => $this->calculateWorkForYear($work, $property, $y),
                    $this->replayFrom($work->opening_accumulated_year, (int) $start->format('Y')),
                    $year,
                )),
                'cerfa_category' => $work->cerfa_category ?: PropertyComponent::CERFA_CATEGORY_FITTINGS,
                'in_service' => $start->format('Y-m-d'),
                'duration' => (int) $work->duration_years,
            ];
        }

        foreach ($property->furniture as $item) {
            $start = $this->planStart($item, $property);

            if ($start->format('Y-m-d') > $closing) {
                continue;
            }

            $lines[] = [
                'type'   => 'furniture',
                'name'   => $item->description,
                'base'   => $this->grossAmount($this->amortizableAmount($item, $property), $item->is_dedicated, $property),
                'annual' => $deductible ? $this->calculateFurnitureForYear($item, $property, $year) : '0',
                'cumul'  => $this->withOpening($item->opening_accumulated_depreciation, $this->replay(
                    fn (int $y) => $this->calculateFurnitureForYear($item, $property, $y),
                    $this->replayFrom($item->opening_accumulated_year, (int) $start->format('Y')),
                    $year,
                )),
                'cerfa_category' => $item->cerfa_category ?: PropertyComponent::CERFA_CATEGORY_OTHER,
                'in_service' => $start->format('Y-m-d'),
                'duration' => (int) $item->duration_years,
            ];
        }

        // Trois des quatre traitements ne produisent AUCUNE ligne ici :
        //   - `expensed` / `excluded` : ce n'est pas une immobilisation. La laisser au bilan
        //     brut ferait apparaître un actif que le cabinet a déjà déduit.
        //   - `capitalized` : les frais sont dans la valeur de référence du bien, donc déjà
        //     dans la base des composants ET dans la case 028. Une ligne de plus les
        //     compterait deux fois.
        if (! $property->emitsSeparateAcquisitionFeeLine()) {
            return $lines;
        }

        foreach (['notary_fees' => 'Frais de notaire', 'agency_fees' => 'Honoraires agence'] as $field => $label) {
            if ((int) $property->$field <= 0) {
                continue;
            }

            // Émise même à dotation nulle, contrairement à calculateAnnualDepreciation() :
            // sans quoi la valeur BRUTE des frais disparaîtrait du bilan une fois amortis.
            // La somme des dotations n'en est pas affectée, une ligne à zéro ajoute zéro.
            //
            // Quote-part appliquée inconditionnellement (plus de condition sur la
            // situation du bien) : les frais d'acquisition portent sur la propriété
            // ENTIÈRE, au même titre que le prix d'achat dont `depreciable_base` tient
            // déjà compte via `quota_share`. Cohérent avec travaux/mobilier, qui ne
            // regardent que `is_dedicated` ci-dessous — jamais la situation du bien.
            $lines[] = [
                'type'   => 'notary',
                'name'   => $label,
                // ⚠️ La quote-part s'applique TOUJOURS, comme à la valeur du bien. Elle était
                // conditionnée à `is_primary_residence` jusqu'au 2026-09-08 : une chambre
                // louée dans un bien qui n'était pas la résidence principale portait alors
                // 100 % de ses frais face à une valeur déjà proratisée.
                'base'   => bcmul((string) $property->$field, $property->quota_share, 0),
                'annual' => $deductible ? $this->calculateAcquisitionFeesForYear($property, $field, $year) : '0',
                'cumul'  => $this->replay(
                    fn (int $y) => $this->calculateAcquisitionFeesForYear($property, $field, $y),
                    (int) $this->planStart(null, $property)->format('Y'),
                    $year,
                ),
                // ⚠️ CORPORELLES, et non incorporelles comme jusqu'au 2026-09-08. Un frais
                // d'acquisition capitalisé fait partie du coût de l'immobilisation qu'il a
                // servi à acquérir (PCG art. 213-8) : il suit les constructions (430/520 du
                // 2033-C, 028/030 du 2033-A). Le classer en 014 laissait l'utilisateur devant
                // une ligne « immobilisations incorporelles » que rien n'expliquait — c'est
                // exactement l'issue #11.
                'cerfa_category' => PropertyComponent::CERFA_CATEGORY_CONSTRUCTIONS,
                'in_service' => $this->planStart(null, $property)->format('Y-m-d'),
                'duration' => $property->acquisitionFeesDurationYears(),
            ];
        }

        return $lines;
    }

    /**
     * Vrai si le bien est entré dans l'activité au plus tard le 31 décembre de l'exercice.
     *
     * C'est la PREMIÈRE mise en location (`Property::activityStartDate()`, micro-BIC
     * compris) qui fait entrer le bien — terrain compris — au bilan, comme elle fait
     * démarrer son plan d'amortissement. Un bien loué en N+1 n'a rien à faire dans la
     * liasse N, même s'il a été acheté avant. Sans date d'activité saisie, c'est le
     * début du réel, comme avant le 2026-10-30.
     */
    public function isInServiceForYear(Property $property, int $year): bool
    {
        return (int) $property->activityStartDate()->format('Y') <= $year;
    }

    /**
     * Vrai si l'exercice est au régime réel, donc si sa dotation se déduit.
     *
     * ⚠️ Avant le début du réel (`rental_start_date`), le bien est au micro-BIC : ses
     * annuités sont RÉPUTÉES PRATIQUÉES. Elles entrent dans le cumul des amortissements
     * (2033-A 030, 2033-C 570/576) mais jamais dans une dotation (2033-B 254, 2033-C
     * dotations, FEC), et ce ne sont pas non plus des amortissements différés (318/350) :
     * elles n'ont jamais été déductibles. C'est la lecture recommandée par le registre des
     * pièges (P04), qui applique par analogie le BOI-BIC-AMT-10-30-30-10 § 470. La lecture
     * du § 480, plus favorable (le plan part de l'ouverture du premier exercice au réel),
     * reste à faire valider : elle se représente en datant chaque composant au début du
     * réel (colonne « Début » de l'éditeur).
     *
     * Jusqu'au 2026-10-30, rien ne bornait la dotation : un meuble acheté avant la mise en
     * location s'amortissait l'année de son achat, avant toute activité.
     */
    public function isDeductibleYear(Property $property, int $year): bool
    {
        return (int) $property->rental_start_date->format('Y') <= $year;
    }

    /**
     * Début du plan d'amortissement d'un actif : sa propre date de mise en service, jamais
     * avant le début de l'activité.
     *
     *   - composant de l'immeuble : `depreciation_start_date`, sinon le début d'activité ;
     *   - travaux : `work_date` ; meuble : `purchase_date` ;
     *   - frais d'acquisition (`$asset = null`) : le début d'activité.
     *
     * Un actif acheté AVANT la première mise en location n'est mis en service qu'à cette
     * date : rien ne s'amortit avant que l'activité existe. C'est le point d'appui UNIQUE
     * du prorata de première année, du terme du plan, du rejeu du cumul et de la colonne
     * « mise en service » du 2033-C — une date prise ailleurs ferait diverger les deux.
     *
     * ⚠️ Le défaut est résolu À LA LECTURE, jamais recopié en base : déplacer la mise en
     * location du bien doit continuer d'entraîner tout le plan avec elle.
     */
    public function planStart(PropertyComponent|PropertyWork|Furniture|null $asset, Property $property): CarbonInterface
    {
        $activity = $property->activityStartDate();

        $own = match (true) {
            $asset instanceof PropertyComponent => $asset->depreciation_start_date,
            $asset instanceof PropertyWork => $asset->work_date,
            $asset instanceof Furniture => $asset->purchase_date,
            default => null,
        };

        return $own !== null && $own->greaterThan($activity) ? $own : $activity;
    }

    /**
     * Assiette amortissable d'un travail ou d'un meuble, avant quote-part.
     *
     * ⚠️ Le HT quand le bien est assujetti à la TVA — la TVA étant récupérée, elle n'entre
     * pas dans le coût de l'immobilisation. La valeur BRUTE portée au bilan était prise en
     * TTC jusqu'au 2026-09-08 alors que la dotation, elle, se calculait déjà sur le HT :
     * les cases 028/044 et le total brut du 2033-C étaient surévaluées de la TVA, et la ligne ne
     * s'amortissait jamais entièrement. Même règle que `expectedAnnualDepreciation()` des
     * deux modèles — à ne pas réécrire une troisième fois.
     */
    private function amortizableAmount(PropertyWork|Furniture $asset, Property $property): string
    {
        return $property->isTvaLiable()
            ? (string) $asset->amount_ht
            : (string) $asset->amount;
    }

    /**
     * Ajoute au cumul rejoué le stock d'amortissements repris d'une comptabilité antérieure.
     *
     * ⚠️ À n'appeler QUE sur un cumul. Un appel sur une dotation d'exercice passerait
     * inaperçu (les tests d'égalité 572 = 254 resteraient verts) tout en gonflant la
     * charge déductible de l'année.
     */
    private function withOpening(?int $opening, string $cumul): string
    {
        return bcadd($cumul, (string) max(0, (int) $opening), 0);
    }

    /**
     * Année où le rejeu doit commencer, compte tenu de ce que le cumul repris couvre déjà.
     *
     * ⚠️ La contrepartie indispensable de `withOpening()`, qui est un `bcadd` pur. Sans cette
     * borne, le stock du cabinet s'ajoutait à un rejeu portant sur LES MÊMES exercices, et la
     * case 030 valait le double. Constaté chez un utilisateur le 2026-09-09 : 9 496 € affichés
     * pour 4 736 € déclarés — soit exactement ses 4 736 € plus 4 760 € de reconstitution.
     *
     * ⚠️ Ne PAS confondre avec `depreciation_start_date`, qui est l'ORIGINE DU PLAN : elle
     * ancre le terme (`planAnnuityForYear()`) et le prorata de première année. La
     * détourner pour retarder le rejeu repousserait la fin des plans d'autant. Ici on ne
     * touche qu'à la borne basse de la SOMME, jamais au plan lui-même.
     *
     * @param  int|null  $coveredThrough  Dernier exercice couvert par le cumul repris, inclus.
     * @param  int       $planStartYear   Année d'origine du plan — plancher, toujours.
     */
    private function replayFrom(?int $coveredThrough, int $planStartYear): int
    {
        return $coveredThrough === null
            ? $planStartYear
            : max($planStartYear, $coveredThrough + 1);
    }

    /** Assiette brute d'un actif, quote-part appliquée s'il n'est pas dédié à la location. */
    private function grossAmount(string $amount, bool $isDedicated, Property $property): string
    {
        return $isDedicated ? $amount : bcmul($amount, $property->quota_share, 0);
    }

    /**
     * Rejoue une dotation de $from à $to inclus et en rend le cumul.
     *
     * Aucune requête dans la boucle : les relations sont déjà chargées.
     */
    private function replay(callable $annualFor, int $from, int $to): string
    {
        $cumul = '0';

        for ($y = $from; $y <= $to; $y++) {
            $cumul = bcadd($cumul, $annualFor($y), 0);
        }

        return $cumul;
    }

    /**
     * Date à laquelle le plan d'un composant démarre — `planStart()` appliqué au composant.
     *
     * Par défaut le début de l'activité (première mise en location). Une date propre au
     * composant traite les mises en service échelonnées (une toiture refaite en 2021 sur un
     * bien loué depuis 2018). Elle ne peut pas précéder le début de l'activité. Le passage
     * du micro-BIC au réel ne se règle plus par elle depuis le 2026-10-30, mais par la date
     * de première mise en location du bien (`activity_start_date`).
     */
    public function componentStartDate(PropertyComponent $component, Property $property): CarbonInterface
    {
        return $this->planStart($component, $property);
    }

    /**
     * Calcule l'amortissement d'un composant immeuble pour une année.
     *
     * ⚠️ La dotation d'une ligne saisie en MONTANTS est celle du cabinet : multipliée par la
     * durée, elle peut dépasser la base (un plan de 20,4 ans saisi sur 21). On n'amortit
     * jamais plus que la valeur : la dernière annuité prend ce qui reste, et rien ensuite.
     * Une ligne ventilée n'est pas concernée, sa dotation est tronquée depuis la base.
     */
    private function calculateComponentForYear(PropertyComponent $component, Property $property, int $year): string
    {
        $annual = (string) $component->annual_depreciation;
        $start = $this->componentStartDate($component, $property);
        $duration = (int) $component->duration_years;
        $annuity = $this->planAnnuityForYear($annual, $start, $duration, $year);

        if ($component->base_source !== PropertyComponent::BASE_SOURCE_MANUAL || bccomp($annuity, '0', 0) <= 0) {
            return $annuity;
        }

        $before = $this->planCumulThrough($annual, $start, $duration, $year - 1);
        $covered = $component->opening_accumulated_year;

        // Le cumul repris remplace le plan sur les exercices qu'il couvre, comme dans le bilan.
        if ($covered !== null && $year > $covered) {
            $before = $this->withOpening(
                $component->opening_accumulated_depreciation,
                bcsub($before, $this->planCumulThrough($annual, $start, $duration, $covered), 0),
            );
        }

        $remaining = bcsub((string) $component->base_amount, $before, 0);

        if (bccomp($remaining, '0', 0) <= 0) {
            return '0';
        }

        return bccomp($annuity, $remaining, 0) > 0 ? $remaining : $annuity;
    }

    /** Somme de `planAnnuityForYear()` de l'origine du plan à $year inclus. */
    private function planCumulThrough(string $annual, CarbonInterface $start, int $duration, int $year): string
    {
        $elapsed = $year - (int) $start->format('Y');

        if ($duration <= 0 || $elapsed < 0) {
            return '0';
        }

        return $elapsed >= $duration
            ? bcmul($annual, (string) $duration, 0)
            : bcadd($this->prorateFirstYear($annual, $start), bcmul($annual, (string) $elapsed, 0), 0);
    }

    /**
     * Calcule l'amortissement de travaux pour une année.
     */
    private function calculateWorkForYear(PropertyWork $work, Property $property, int $year): string
    {
        // ⚠️ PAS de quote-part ici : `annual_depreciation` la porte DÉJÀ.
        // `PropertyWork::expectedAnnualDepreciation()` l'applique à l'assiette avant division,
        // et le hook `saving` fige le résultat en base. La réappliquer à la lecture donnait
        // `q² × montant / durée` — invisible à quote-part 1, soit la quasi-totalité des
        // dossiers, et 47,50 €/an d'écart sur 10 000 € de travaux à 95 %. Elle rendait aussi
        // la ligne incohérente avec sa propre valeur brute, qui n'applique `q` qu'une fois
        // (`grossAmount()`) : `base / durée` ne retombait pas sur `annual`.
        return $this->planAnnuityForYear(
            (string) $work->annual_depreciation,
            $this->planStart($work, $property),
            (int) $work->duration_years,
            $year,
        );
    }

    /**
     * Calcule l'amortissement d'un meuble pour une année.
     */
    private function calculateFurnitureForYear(Furniture $item, Property $property, int $year): string
    {
        // ⚠️ Idem : `Furniture::expectedAnnualDepreciation()` a déjà appliqué la quote-part.
        return $this->planAnnuityForYear(
            (string) $item->annual_depreciation,
            $this->planStart($item, $property),
            (int) $item->duration_years,
            $year,
        );
    }

    /**
     * Calcule l'amortissement des frais de notaire ou d'agence pour une année (linéaire).
     *
     * La durée et le traitement sont désormais des données du bien
     * (`acquisition_fees_duration`, `acquisition_fees_treatment`). Les 25 ans en dur,
     * qui ont régné jusqu'au 2026-09-04, amortissaient une seconde fois des frais que
     * beaucoup de cabinets passent en charges l'année de l'acquisition.
     */
    private function calculateAcquisitionFeesForYear(Property $property, string $field, int $year): string
    {
        // Sous `capitalized` les frais s'amortissent bien, mais à travers les composants du
        // bien : les compter aussi ici doublerait la charge de l'exercice.
        if (! $property->emitsSeparateAcquisitionFeeLine()) {
            return '0';
        }

        $duration = $property->acquisitionFeesDurationYears();

        if ($duration <= 0) {
            return '0';
        }

        $annual = bcdiv((string) $property->$field, (string) $duration, 0);

        // ⚠️ Quote-part TOUJOURS, comme sur la valeur brute de la ligne. Elle était
        // conditionnée à `is_primary_residence`, ce qui laissait un bien partiellement loué
        // amortir 100 % de ses frais face à une base déjà proratisée.
        $annual = bcmul($annual, $property->quota_share, 0);

        return $this->planAnnuityForYear($annual, $this->planStart(null, $property), $duration, $year);
    }

    /**
     * Dotation d'un plan linéaire pour une année : prorata la première, annuité pleine
     * ensuite, et le RELIQUAT de la première année l'année qui suit le terme nominal.
     *
     * ⚠️ Un plan qui ne démarre pas un 1er janvier dure `duration + 1` exercices. Jusqu'au
     * 2026-10-16, les quatre familles d'actifs arrêtaient le plan à `startYear + duration - 1` :
     * la part rognée la première année n'était jamais reprise, et un meuble mis en service
     * le 1er juillet sur 10 ans n'amortissait que 95 % de sa base (ticket Zammad #30065).
     * Le reliquat se calcule par différence, jamais par un second prorata : c'est ce qui
     * garantit que le cumul retombe exactement sur `annual × duration`, au centime.
     */
    private function planAnnuityForYear(string $annual, CarbonInterface $start, int $duration, int $year): string
    {
        $startYear = (int) $start->format('Y');

        if ($duration <= 0 || $year < $startYear) {
            return '0';
        }

        $firstYear = $this->prorateFirstYear($annual, $start);

        if ($year === $startYear) {
            return $firstYear;
        }

        $nominalEnd = $startYear + $duration - 1;

        if ($year <= $nominalEnd) {
            return $annual;
        }

        // Exercice de rattrapage : n'existe que si la première année a été rognée.
        return $year === $nominalEnd + 1
            ? bcsub($annual, $firstYear, 0)
            : '0';
    }

    /**
     * Réduit une dotation annuelle au prorata des jours restants dans l'année,
     * la journée de départ comprise (BOI-BIC-AMT-20-10 § 20).
     *
     * ⚠️ Ne pas revenir à `diffInDays(...) + 1`, la formule d'avant le 2026-09-03 :
     * `Carbon::diffInDays()` rend un flottant qui inclut DÉJÀ la journée en cours
     * (du 1er janvier au 31 décembre 23 h 59 : 364,999…), donc le « + 1 » la comptait
     * une seconde fois. Toute première année était majorée de 1/365, soit +0,27 % —
     * un bien loué au 1er janvier amortissait 100,27 % de sa dotation.
     *
     * `dayOfYear` est un entier exact et ne dépend pas du comportement de Carbon.
     *
     * Arrondi au centime le plus proche, et non tronqué (OpenProject n° 2945) : `bcmul(…, 0)`
     * coupait les décimales, et un canapé de 1 200 € sur 5 ans mis en service le 15/12
     * (24 000 × 17/365 = 1 117,8 centimes) amortissait 11,17 € au lieu de 11,18 €. Le
     * reliquat de la dernière année se calcule par différence : le cumul ne bouge pas.
     * Pas de `bcround()` : il n'existe qu'à partir de PHP 8.4, et composer accepte 8.3.
     *
     * @param  string  $annual  Dotation annuelle pleine, en centimes (chaîne bcmath)
     * @return string           Dotation proratisée, en centimes
     */
    private function prorateFirstYear(string $annual, CarbonInterface $start): string
    {
        ['days' => $remainingDays, 'of' => $daysInYear] = $this->firstYearProrata($start);

        $exact = bcdiv(bcmul($annual, (string) $remainingDays, 0), (string) $daysInYear, 10);

        return bcadd($exact, bccomp($exact, '0', 10) < 0 ? '-0.5' : '0.5', 0);
    }

    /**
     * Prorata de la première année d'un plan : jours restants, journée de départ comprise,
     * sur le nombre de jours de l'année. Un plan qui démarre un 1er janvier rend 365/365.
     *
     * Public pour que l'annexe de la liasse et l'onglet « Plan d'amortissement » impriment la
     * fraction que le calcul applique réellement (issue #13), et pas une seconde formule.
     *
     * @return array{days: int, of: int}
     */
    public function firstYearProrata(CarbonInterface $start): array
    {
        $daysInYear = $start->isLeapYear() ? 366 : 365;

        return ['days' => $daysInYear - $start->dayOfYear + 1, 'of' => $daysInYear];
    }

    /**
     * Plan d'amortissement complet de chaque actif du bien, année par année, de la mise en
     * service au terme (issue #13, OpenProject n° 1171).
     *
     * ⚠️ Aucune règle de calcul ici : chaque annuité vient des MÊMES méthodes que la liasse
     * (`calculate*ForYear()`), et chaque cumul de la même somme que
     * `depreciationDetailForYear()` (`withOpening()` + `replay()` borné par `replayFrom()`).
     * `DepreciationPlanTest` vérifie l'égalité des cumuls année par année : un plan qui
     * dirait autre chose que l'annexe du PDF serait pire que pas de plan.
     *
     * Contrairement à `depreciationDetailForYear()`, les actifs pas encore en service sont
     * rendus : un plan se lit aussi vers l'avenir.
     *
     * Par année : `annual` est l'annuité du PLAN ; `deducted` ce qui en est déductible, soit
     * 0 avant le début du réel, où l'annuité est réputée pratiquée (`isDeductibleYear()`).
     * Le plafonnement de l'art. 39 C, global au bien, n'est pas réparti par actif : il se lit
     * au 2033-B (ligne 318) et dans le suivi des amortissements différés.
     *
     * @return list<array{
     *     type: string, name: string, cerfa_category: string, base: int, duration: int,
     *     in_service: string, full_annual: int, prorata: array{days: int, of: int},
     *     opening: int, opening_year: ?int, last_year: int,
     *     years: list<array{year: int, annual: int, deducted: int, cumul: int, remaining: int}>
     * }>
     */
    public function planForProperty(Property $property): array
    {
        $assets = [];

        foreach ($property->components as $component) {
            $assets[] = [
                'type' => 'building',
                'name' => $component->name,
                'cerfa_category' => $component->cerfaCategory(),
                'base' => (string) $component->base_amount,
                'duration' => (int) $component->duration_years,
                'full_annual' => (string) $component->annual_depreciation,
                'start' => $this->planStart($component, $property),
                'opening' => (int) $component->opening_accumulated_depreciation,
                'opening_year' => $component->opening_accumulated_year,
                'for' => fn (int $y) => $this->calculateComponentForYear($component, $property, $y),
            ];
        }

        foreach ($property->works as $work) {
            $assets[] = [
                'type' => 'work',
                'name' => $work->description,
                'cerfa_category' => $work->cerfa_category ?: PropertyComponent::CERFA_CATEGORY_FITTINGS,
                'base' => $this->grossAmount($this->amortizableAmount($work, $property), $work->is_dedicated, $property),
                'duration' => (int) $work->duration_years,
                'full_annual' => (string) $work->annual_depreciation,
                'start' => $this->planStart($work, $property),
                'opening' => (int) $work->opening_accumulated_depreciation,
                'opening_year' => $work->opening_accumulated_year,
                'for' => fn (int $y) => $this->calculateWorkForYear($work, $property, $y),
            ];
        }

        foreach ($property->furniture as $item) {
            $assets[] = [
                'type' => 'furniture',
                'name' => $item->description,
                'cerfa_category' => $item->cerfa_category ?: PropertyComponent::CERFA_CATEGORY_OTHER,
                'base' => $this->grossAmount($this->amortizableAmount($item, $property), $item->is_dedicated, $property),
                'duration' => (int) $item->duration_years,
                'full_annual' => (string) $item->annual_depreciation,
                'start' => $this->planStart($item, $property),
                'opening' => (int) $item->opening_accumulated_depreciation,
                'opening_year' => $item->opening_accumulated_year,
                'for' => fn (int $y) => $this->calculateFurnitureForYear($item, $property, $y),
            ];
        }

        if ($property->emitsSeparateAcquisitionFeeLine()) {
            $duration = $property->acquisitionFeesDurationYears();

            foreach (['notary_fees' => 'Frais de notaire', 'agency_fees' => 'Honoraires agence'] as $field => $label) {
                if ((int) $property->$field <= 0) {
                    continue;
                }

                $assets[] = [
                    'type' => 'notary',
                    'name' => $label,
                    'cerfa_category' => PropertyComponent::CERFA_CATEGORY_CONSTRUCTIONS,
                    'base' => bcmul((string) $property->$field, $property->quota_share, 0),
                    'duration' => $duration,
                    // Même arrondi que `calculateAcquisitionFeesForYear()` : division, puis quote-part.
                    'full_annual' => $duration > 0
                        ? bcmul(bcdiv((string) $property->$field, (string) $duration, 0), $property->quota_share, 0)
                        : '0',
                    'start' => $this->planStart(null, $property),
                    'opening' => 0,
                    'opening_year' => null,
                    'for' => fn (int $y) => $this->calculateAcquisitionFeesForYear($property, $field, $y),
                ];
            }
        }

        return array_map(fn (array $asset) => $this->planRows($property, $asset), $assets);
    }

    /** Déroule le plan d'un actif préparé par `planForProperty()`. */
    private function planRows(Property $property, array $asset): array
    {
        $start = $asset['start'];
        $startYear = (int) $start->format('Y');
        $prorata = $this->firstYearProrata($start);

        // Un plan qui ne démarre pas un 1er janvier dure `duration + 1` exercices
        // (voir `planAnnuityForYear()`).
        $lastYear = $startYear + max(0, $asset['duration']) - ($prorata['days'] === $prorata['of'] ? 1 : 0);
        $from = $this->replayFrom($asset['opening_year'], $startYear);
        $base = (int) $asset['base'];
        $cumul = max(0, $asset['opening']);
        $years = [];

        for ($y = $from; $y <= $lastYear; $y++) {
            $annual = (int) ($asset['for'])($y);

            // Valeur entièrement amortie avant le terme nominal (dotation reprise d'un
            // cabinet) : le plan s'arrête là, sans lignes à zéro.
            if ($annual === 0 && $years !== [] && $base > 0 && $cumul >= $base) {
                $lastYear = $y - 1;
                break;
            }

            $cumul += $annual;

            $years[] = [
                'year' => $y,
                'annual' => $annual,
                'deducted' => $this->isDeductibleYear($property, $y) ? $annual : 0,
                'cumul' => $cumul,
                'remaining' => $base - $cumul,
            ];
        }

        return [
            'type' => $asset['type'],
            'name' => $asset['name'],
            'cerfa_category' => $asset['cerfa_category'],
            'base' => $base,
            'duration' => $asset['duration'],
            'in_service' => $start->format('Y-m-d'),
            'full_annual' => (int) $asset['full_annual'],
            'prorata' => $prorata,
            'opening' => max(0, $asset['opening']),
            'opening_year' => $asset['opening_year'],
            'last_year' => $lastYear,
            'years' => $years,
        ];
    }
}
