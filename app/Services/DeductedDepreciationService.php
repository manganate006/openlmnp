<?php

namespace App\Services;

use App\Models\FiscalYear;
use App\Models\Property;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

/**
 * Amortissements admis en déduction, détaillés par catégorie fiscale — issue #33
 * (CGI art. 150 VB III, loi de finances pour 2025 art. 84) : à la revente, la
 * plus-value réintègre les amortissements admis en déduction de l'immeuble (composants),
 * des travaux et des frais d'acquisition amortis, mais JAMAIS ceux du mobilier, ni un
 * amortissement réputé différé (art. 39 C) resté inutilisé.
 *
 * `fiscal_years` ne stocke que des totaux globaux (`total_depreciation`,
 * `capped_depreciation`, `deferred_depreciation`…) : impossible d'en tirer la part
 * réellement imputable à l'immeuble. Ce service REJOUE la chaîne d'exercices d'un
 * utilisateur pour reconstituer cette répartition, SANS RIEN ÉCRIRE : il relit les totaux
 * déjà stockés par `FiscalYearService` et les complète, il ne les recalcule jamais
 * différemment.
 *
 * ⚠️ Convention arbitrée (à reprendre à l'identique dans l'aide in-app, les docblocs et
 * tout endroit qui la cite) :
 *
 *  - « Réintégrable » = building + works + notary de `DepreciationService::
 *    calculateAnnualDepreciation()`. « Non réintégrable » = furniture.
 *  - Dans un exercice, ce qui est déduit (`capped_depreciation`) s'impute D'ABORD sur
 *    l'amortissement DE l'exercice (`total_depreciation`), PUIS sur le stock de reports,
 *    le plus ANCIEN d'abord — l'arithmétique même de `FiscalYearService::computeTotals()` :
 *    déduit de l'année = min(capped, total) ; repris du stock = capped − ce montant.
 *  - Un montant déduit DE L'AMORTISSEMENT D'UNE ANNÉE se répartit entre catégories (et
 *    entre biens) au PRORATA de la composition de l'amortissement de CETTE année. Un
 *    report garde la composition de l'année où il est né ; en le consommant, il apporte
 *    cette même composition — jamais recalculée après coup.
 *  - Le report d'ouverture d'une reprise (`opening_deferred_depreciation`) n'a AUCUNE
 *    composition connue : bucket « non ventilé », jamais deviné.
 *  - Exercices clôturés : leurs totaux stockés font foi, jamais réécrits. La composition
 *    de l'année est recalculée via `calculateAnnualDepreciation()` (pur, par bien), puis
 *    MISE À L'ÉCHELLE sur le `total_depreciation` STOCKÉ — exact au centime, y compris si
 *    le stocké diverge du recalcul en direct (donnée modifiée depuis la clôture).
 *
 * RÈGLE D'ARRONDI, unique dans tout le service (`splitByWeights()`) : dans un ORDRE FIXE
 * — catégories [réintégrable, meubles, non ventilé], puis, à l'intérieur du réintégrable,
 * les biens par id croissant —, chaque part sauf la DERNIÈRE de la séquence est tronquée
 * vers le bas (bcdiv, échelle 0), et la dernière reçoit le reste exact. Aucun centime
 * perdu, aucun inventé. C'est cette règle, appliquée à l'exemple de l'issue #33 (3 000 €
 * calculés dont 2 500 immeuble / 500 meubles un exercice, 4 000 € déduits l'exercice
 * suivant dont 1 000 € repris sur ce report), qui donne exactement 3 333,33 € de part
 * réintégrable déduite au second exercice.
 *
 * Avec beaucoup de biens, le dernier (par id) peut en théorie absorber quelques centimes
 * de troncature supplémentaires : négligeable devant le caractère ESTIMATIF de ce service
 * — aucune instruction BOFiP ne commente encore ce III de l'art. 150 VB.
 *
 * Service de LECTURE PURE : aucune écriture en base. bcmath, centimes partout. ⚠️ Comme
 * `FiscalYearService`, les requêtes passent par `withoutGlobalScopes()` + filtre explicite
 * `user_id` : `BelongsToUserScope` ne filtre QUE si `Auth::check()`, et ce service doit
 * rester utilisable hors requête HTTP (console, autre utilisateur que celui connecté).
 */
class DeductedDepreciationService
{
    public function __construct(
        private DepreciationService $depreciationService = new DepreciationService(),
        private FiscalYearService $fiscalYearService = new FiscalYearService(
            new DepreciationService(),
            new AccountingEntryService(new DepreciationService()),
        ),
    ) {}

    /**
     * Rejoue la chaîne d'exercices d'un utilisateur et rend, pour chaque année et pour
     * chaque bien, ce qui a été admis en déduction.
     *
     * @return array{
     *     years: array<int, array{
     *         year: int,
     *         deducted: array{
     *             reintegrable: int, furniture: int, unallocated: int,
     *             from_year: array{reintegrable: int, furniture: int, unallocated: int},
     *             from_carryforward: array{reintegrable: int, furniture: int, unallocated: int},
     *         },
     *         stock_end: array{reintegrable: int, furniture: int, unallocated: int},
     *     }>,
     *     properties: list<array{property_id: int, cumulative_reintegrable: int, by_year: array<int, int>}>,
     * }
     */
    public function forUser(User $user): array
    {
        $fiscalYears = FiscalYear::withoutGlobalScopes()
            ->where('user_id', $user->id)
            ->orderBy('year')
            ->get()
            ->keyBy(fn (FiscalYear $fiscalYear) => (int) $fiscalYear->year);

        $properties = Property::withoutGlobalScopes()
            ->where('user_id', $user->id)
            ->with(['components', 'works', 'furniture'])
            ->orderBy('id')
            ->get();

        $cumulative = [];
        foreach ($properties as $property) {
            $cumulative[$property->id] = [
                'property_id' => $property->id,
                'cumulative_reintegrable' => 0,
                'by_year' => [],
            ];
        }

        $stock = [];
        $years = [];

        foreach ($fiscalYears as $year => $fiscalYear) {
            $previousFiscalYear = $fiscalYears->get($year - 1);

            if (! $this->fiscalYearService->previousYearIsUsable($fiscalYear, $previousFiscalYear)) {
                // Soit le tout premier exercice de la chaîne, soit un N-1 vide alors que
                // CET exercice porte des soldes d'ouverture (même règle que
                // `FiscalYearService::carriedForwardDeferred()`) : ce que la réplication
                // avait accumulé jusqu'ici (0, dans les deux cas, par construction) est
                // remplacé par le report d'ouverture — de composition INCONNUE.
                $stock = [];

                $opening = (int) $fiscalYear->opening_deferred_depreciation;

                if ($opening > 0) {
                    $stock[] = [
                        'origin_year' => null,
                        'reintegrable' => 0,
                        'reintegrable_by_property' => [],
                        'furniture' => 0,
                        'unallocated' => $opening,
                    ];
                }
            }

            $storedTotal = (int) $fiscalYear->total_depreciation;
            $storedCapped = (int) $fiscalYear->capped_depreciation;

            $composition = $this->yearComposition($properties, $year, $storedTotal);

            $fromCurrentYear = min($storedCapped, $storedTotal);
            $fromCarryforward = max(0, $storedCapped - $fromCurrentYear);

            $currentSplit = $this->splitCategories($fromCurrentYear, $composition);
            $currentSplitByProperty = $this->splitAmongProperties(
                $currentSplit['reintegrable'],
                $composition['reintegrable_by_property'],
            );

            // Ce qui reste de l'amortissement de CETTE année, non déduit cette année :
            // par SIMPLE COMPLÉMENT (jamais une seconde troncature), donc toujours exact.
            $deferredThisYear = [
                'reintegrable' => $composition['reintegrable'] - $currentSplit['reintegrable'],
                'reintegrable_by_property' => $this->subtractWeights(
                    $composition['reintegrable_by_property'],
                    $currentSplitByProperty,
                ),
                'furniture' => $composition['furniture'] - $currentSplit['furniture'],
                'unallocated' => $composition['unallocated'] - $currentSplit['unallocated'],
            ];

            [$stockSplit, $stockSplitByProperty, $stock] = $this->consumeStock($stock, $fromCarryforward);

            if ($deferredThisYear['reintegrable'] + $deferredThisYear['furniture'] + $deferredThisYear['unallocated'] > 0) {
                $stock[] = [
                    'origin_year' => $year,
                    'reintegrable' => $deferredThisYear['reintegrable'],
                    'reintegrable_by_property' => $deferredThisYear['reintegrable_by_property'],
                    'furniture' => $deferredThisYear['furniture'],
                    'unallocated' => $deferredThisYear['unallocated'],
                ];
            }

            $deductedReintegrableByProperty = $this->addWeights($currentSplitByProperty, $stockSplitByProperty);

            foreach ($deductedReintegrableByProperty as $propertyId => $amount) {
                if (! isset($cumulative[$propertyId])) {
                    // Bien supprimé depuis : on continue de compter ce qu'il a réellement
                    // reçu, plutôt que de le faire disparaître de l'historique.
                    $cumulative[$propertyId] = [
                        'property_id' => $propertyId,
                        'cumulative_reintegrable' => 0,
                        'by_year' => [],
                    ];
                }

                $cumulative[$propertyId]['cumulative_reintegrable'] += $amount;
                $cumulative[$propertyId]['by_year'][$year] = $amount;
            }

            $years[$year] = [
                'year' => $year,
                'deducted' => [
                    'reintegrable' => $currentSplit['reintegrable'] + $stockSplit['reintegrable'],
                    'furniture' => $currentSplit['furniture'] + $stockSplit['furniture'],
                    'unallocated' => $currentSplit['unallocated'] + $stockSplit['unallocated'],
                    'from_year' => $currentSplit,
                    'from_carryforward' => $stockSplit,
                ],
                'stock_end' => $this->sumStock($stock),
            ];
        }

        return [
            'years' => $years,
            'properties' => array_values($cumulative),
        ];
    }

    /**
     * Même calcul, limité à un seul exercice : la ligne de `forUser()` qui le concerne,
     * ou une ligne à zéro si l'exercice n'a pas (ou pas encore) de calcul.
     *
     * @return array{
     *     year: int,
     *     deducted: array{
     *         reintegrable: int, furniture: int, unallocated: int,
     *         from_year: array{reintegrable: int, furniture: int, unallocated: int},
     *         from_carryforward: array{reintegrable: int, furniture: int, unallocated: int},
     *     },
     *     stock_end: array{reintegrable: int, furniture: int, unallocated: int},
     * }
     */
    public function forFiscalYear(FiscalYear $fiscalYear): array
    {
        $result = $this->forUser($fiscalYear->user);

        return $result['years'][(int) $fiscalYear->year] ?? $this->emptyYearRow((int) $fiscalYear->year);
    }

    /**
     * Même calcul, limité à un seul bien : son cumul réintégrable depuis l'acquisition,
     * avec le détail année par année.
     *
     * @return array{property_id: int, cumulative_reintegrable: int, by_year: array<int, int>}
     */
    public function forProperty(Property $property): array
    {
        $result = $this->forUser($property->user);

        foreach ($result['properties'] as $row) {
            if ($row['property_id'] === $property->id) {
                return $row;
            }
        }

        return ['property_id' => $property->id, 'cumulative_reintegrable' => 0, 'by_year' => []];
    }

    private function emptyYearRow(int $year): array
    {
        $zero = ['reintegrable' => 0, 'furniture' => 0, 'unallocated' => 0];

        return [
            'year' => $year,
            'deducted' => ['reintegrable' => 0, 'furniture' => 0, 'unallocated' => 0, 'from_year' => $zero, 'from_carryforward' => $zero],
            'stock_end' => $zero,
        ];
    }

    /**
     * Composition de l'amortissement d'UNE année, recalculée bien par bien via
     * `DepreciationService::calculateAnnualDepreciation()` (pur), puis mise à l'échelle sur
     * $storedTotal — qui fait foi, qu'il s'agisse d'un exercice clôturé ou d'un brouillon.
     *
     * @param  Collection<int, Property>  $properties
     * @return array{reintegrable: int, reintegrable_by_property: array<int, int>, furniture: int, unallocated: int}
     */
    private function yearComposition(Collection $properties, int $year, int $storedTotal): array
    {
        $reintegrableByProperty = [];
        $reintegrableLive = 0;
        $furnitureLive = 0;

        foreach ($properties as $property) {
            $detail = $this->depreciationService->calculateAnnualDepreciation($property, $year);

            $propertyReintegrable = (int) bcadd(bcadd($detail['building'], $detail['works'], 0), $detail['notary'], 0);
            $reintegrableByProperty[$property->id] = $propertyReintegrable;
            $reintegrableLive += $propertyReintegrable;
            $furnitureLive += (int) $detail['furniture'];
        }

        $liveTotal = $reintegrableLive + $furnitureLive;

        if ($liveTotal <= 0 || $storedTotal <= 0) {
            // Composition inconnaissable (rien à recalculer, ou total stocké nul) : le
            // montant stocké, s'il y en a un, part entièrement en « non ventilé » — jamais
            // deviné, même règle que le report d'ouverture d'une reprise.
            return [
                'reintegrable' => 0,
                'reintegrable_by_property' => array_fill_keys(array_keys($reintegrableByProperty), 0),
                'furniture' => 0,
                'unallocated' => max(0, $storedTotal),
            ];
        }

        // Le ratio réintégrable/total est toujours ≤ 1 : multiplié par N'IMPORTE QUEL
        // $storedTotal (inférieur OU supérieur à $liveTotal), le résultat reste ≤ $storedTotal
        // — la mise à l'échelle est donc sûre même quand le stocké diverge du direct.
        $reintegrableScaled = (int) bcdiv(bcmul((string) $storedTotal, (string) $reintegrableLive, 0), (string) $liveTotal, 0);
        $furnitureScaled = $storedTotal - $reintegrableScaled;

        return [
            'reintegrable' => $reintegrableScaled,
            'reintegrable_by_property' => $this->splitAmongProperties($reintegrableScaled, $reintegrableByProperty),
            'furniture' => $furnitureScaled,
            'unallocated' => 0,
        ];
    }

    /**
     * Répartit $amount entre les trois catégories de $basis (réintégrable, meubles, non
     * ventilé — toujours dans cet ordre), selon la règle d'arrondi documentée en tête de
     * fichier.
     *
     * @param  array{reintegrable: int, furniture: int, unallocated: int}  $basis
     * @return array{reintegrable: int, furniture: int, unallocated: int}
     */
    private function splitCategories(int $amount, array $basis): array
    {
        return $this->splitByWeights($amount, [
            'reintegrable' => $basis['reintegrable'],
            'furniture' => $basis['furniture'],
            'unallocated' => $basis['unallocated'],
        ]);
    }

    /**
     * Répartit $amount entre des biens selon leurs poids $weights (centimes de réintégrable
     * de l'année ou de l'entrée de report concernée), biens à poids NUL exclus d'office —
     * un bien qui n'a rien produit cette composition-ci ne doit jamais hériter d'un centime
     * d'arrondi qui ne lui appartient pas.
     *
     * @param  array<int, int>  $weights
     * @return array<int, int>
     */
    private function splitAmongProperties(int $amount, array $weights): array
    {
        $result = array_fill_keys(array_keys($weights), 0);

        $nonZero = array_filter($weights, fn (int $weight) => $weight > 0);

        if ($nonZero === [] || $amount <= 0) {
            return $result;
        }

        foreach ($this->splitByWeights($amount, $nonZero) as $propertyId => $share) {
            $result[$propertyId] = $share;
        }

        return $result;
    }

    /**
     * Primitive d'arrondi UNIQUE du service (voir le docblock de la classe) : répartit
     * $amount selon $weights, dans l'ORDRE DE PASSAGE du tableau. À chaque étape, la part
     * courante est tronquée vers le bas au prorata du poids restant ($amount et $weights
     * diminuant ensemble), SAUF la dernière clé, qui reçoit tout ce qu'il reste — jamais
     * négatif, jamais au-delà de $amount, et la somme retombe toujours exactement sur
     * $amount.
     *
     * @param  array<int|string, int>  $weights
     * @return array<int|string, int>
     */
    private function splitByWeights(int $amount, array $weights): array
    {
        $keys = array_keys($weights);
        $lastIndex = count($keys) - 1;

        if ($lastIndex < 0) {
            return [];
        }

        $result = [];
        $remainingAmount = max(0, $amount);
        $remainingWeight = array_sum($weights);

        foreach ($keys as $index => $key) {
            $weight = $weights[$key];

            if ($index === $lastIndex || $remainingWeight <= 0) {
                $result[$key] = $remainingAmount;
                $remainingAmount = 0;

                continue;
            }

            $share = (int) bcdiv(bcmul((string) $remainingAmount, (string) $weight, 0), (string) $remainingWeight, 0);
            $result[$key] = $share;
            $remainingAmount -= $share;
            $remainingWeight -= $weight;
        }

        return $result;
    }

    /**
     * Consomme $amount sur le stock de reports, le plus ANCIEN d'abord (premier élément du
     * tableau). Une entrée partiellement consommée garde sa composition propre pour le
     * reliquat — jamais recalculée.
     *
     * @param  list<array{origin_year: ?int, reintegrable: int, reintegrable_by_property: array<int, int>, furniture: int, unallocated: int}>  $stock
     * @return array{0: array{reintegrable: int, furniture: int, unallocated: int}, 1: array<int, int>, 2: list<array<string, mixed>>}
     */
    private function consumeStock(array $stock, int $amount): array
    {
        $taken = ['reintegrable' => 0, 'furniture' => 0, 'unallocated' => 0];
        $takenByProperty = [];
        $remaining = $amount;
        $newStock = [];

        foreach ($stock as $entry) {
            if ($remaining <= 0) {
                $newStock[] = $entry;

                continue;
            }

            $entryTotal = $entry['reintegrable'] + $entry['furniture'] + $entry['unallocated'];

            if ($entryTotal <= $remaining) {
                $taken['reintegrable'] += $entry['reintegrable'];
                $taken['furniture'] += $entry['furniture'];
                $taken['unallocated'] += $entry['unallocated'];
                $takenByProperty = $this->addWeights($takenByProperty, $entry['reintegrable_by_property']);
                $remaining -= $entryTotal;

                continue; // Entrée épuisée : elle ne revient pas dans le stock.
            }

            $split = $this->splitCategories($remaining, $entry);
            $splitByProperty = $this->splitAmongProperties($split['reintegrable'], $entry['reintegrable_by_property']);

            $taken['reintegrable'] += $split['reintegrable'];
            $taken['furniture'] += $split['furniture'];
            $taken['unallocated'] += $split['unallocated'];
            $takenByProperty = $this->addWeights($takenByProperty, $splitByProperty);

            $newStock[] = [
                'origin_year' => $entry['origin_year'],
                'reintegrable' => $entry['reintegrable'] - $split['reintegrable'],
                'reintegrable_by_property' => $this->subtractWeights($entry['reintegrable_by_property'], $splitByProperty),
                'furniture' => $entry['furniture'] - $split['furniture'],
                'unallocated' => $entry['unallocated'] - $split['unallocated'],
            ];

            $remaining = 0;
        }

        return [$taken, $takenByProperty, $newStock];
    }

    /** @return array{reintegrable: int, furniture: int, unallocated: int} */
    private function sumStock(array $stock): array
    {
        $sum = ['reintegrable' => 0, 'furniture' => 0, 'unallocated' => 0];

        foreach ($stock as $entry) {
            $sum['reintegrable'] += $entry['reintegrable'];
            $sum['furniture'] += $entry['furniture'];
            $sum['unallocated'] += $entry['unallocated'];
        }

        return $sum;
    }

    /** @return array<int, int> */
    private function addWeights(array $a, array $b): array
    {
        foreach ($b as $key => $value) {
            $a[$key] = ($a[$key] ?? 0) + $value;
        }

        return $a;
    }

    /** @return array<int, int> */
    private function subtractWeights(array $a, array $b): array
    {
        foreach ($b as $key => $value) {
            $a[$key] = ($a[$key] ?? 0) - $value;
        }

        return $a;
    }
}
