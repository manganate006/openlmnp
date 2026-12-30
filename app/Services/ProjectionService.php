<?php

namespace App\Services;

use App\Models\Expense;
use App\Models\FiscalYear;
use App\Models\Income;
use App\Models\Property;
use App\Models\User;
use App\Support\MicroBicRules;

/**
 * Projection pluriannuelle du résultat, partagée par l'écran `Projection` et l'outil MCP
 * `get_projection`, qui en tenaient chacun une copie. Montants en centimes.
 *
 * Deux sortes d'années :
 *  - l'année en cours et les précédentes, un exercice clôturé, et toute année future dont les
 *    recettes et les charges sont saisies : le résultat de la LIASSE
 *    (`TaxReturnService::resultSummary()`), sans croissance appliquée ;
 *  - une année future sans saisie : recettes et charges estimées sur la moyenne des années
 *    connues, croissance composée appliquée, emprunts lus dans leur échéancier, dotation de
 *    `DepreciationService`, plafond de `FiscalYearService::applyDepreciationCeiling()`.
 */
class ProjectionService
{
    public function __construct(
        private TaxReturnService $taxReturnService,
        private FiscalYearService $fiscalYearService,
        private DepreciationService $depreciationService,
        private LoanService $loanService,
    ) {}

    /**
     * @return list<array<string, int|bool|string>>
     */
    public function rows(User $user, int $startYear, int $years, float $incomeGrowth = 0, float $expenseGrowth = 0): array
    {
        $properties = Property::withoutGlobalScopes()->where('user_id', $user->id)->get();

        $rows = [];
        $deferred = $this->storedExercise($user, $startYear - 1)?->deferred_depreciation ?? 0;

        for ($i = 0; $i < $years; $i++) {
            $year = $startYear + $i;

            $row = $this->isEstimated($user, $properties, $year)
                ? $this->estimatedYear($properties, $year, (int) $deferred, self::growthFactor($incomeGrowth, $i), self::growthFactor($expenseGrowth, $i))
                : $this->recordedYear($user, $properties, $year, $i > 0 ? (int) $deferred : null);

            $deferred = $row['deferred'];
            $rent = $row['rent'];
            unset($row['rent']);

            // Micro-BIC : taux centralisés (App\Support\MicroBicRules), sur les loyers bruts hors
            // avantage en nature.
            $classifiedRate = MicroBicRules::rate(Property::CLASSIFICATION_CLASSIFIED, $year);
            $unclassifiedRate = MicroBicRules::rate(Property::CLASSIFICATION_UNCLASSIFIED, $year);

            $microBic50 = self::percentage($rent, bcsub('100', (string) $classifiedRate, 4));
            $microBic50Available = MicroBicRules::isAvailable(Property::CLASSIFICATION_CLASSIFIED, $year, $rent);

            $rows[] = ['year' => $year] + $row + $this->depreciationByKind($properties, $year) + [
                'micro_bic_50' => $microBic50,
                'micro_bic_30' => self::percentage($rent, bcsub('100', (string) $unclassifiedRate, 4)),
                'micro_bic_50_available' => $microBic50Available,
                'micro_bic_30_available' => MicroBicRules::isAvailable(Property::CLASSIFICATION_UNCLASSIFIED, $year, $rent),
                'recommended' => ($microBic50Available && $row['fiscal_result'] >= $microBic50) ? 'micro_bic' : 'real',
            ];
        }

        return $rows;
    }

    /**
     * Moyennes annuelles d'un bien sur ses années saisies, quote-part appliquée aux seules
     * charges partagées retenues (`shared_retained`).
     *
     * @return array{gross: int, fees: int, private_use: int, rent: int, dedicated: int, shared: int, shared_retained: int}
     */
    public function averages(Property $property): array
    {
        return $this->incomeOf($property) + $this->expensesOf($property);
    }

    /** Une année future à laquelle il manque des recettes ou des charges s'estime ; les autres se lisent. */
    private function isEstimated(User $user, iterable $properties, int $year): bool
    {
        if ($year <= now()->year || $this->storedExercise($user, $year)?->status === FiscalYear::STATUS_CLOSED) {
            return false;
        }

        foreach ($properties as $property) {
            foreach ([['incomes', 'income_date'], ['expenses', 'expense_date']] as [$relation, $date]) {
                if ($property->$relation()->exists() && ! $property->$relation()->whereYear($date, $year)->exists()) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Année lue dans la liasse. Son report d'amortissements vient de l'exercice précédent
     * enregistré ; s'il n'existe pas, la projection le remplace par le sien (`$projectedDeferred`).
     *
     * @return array<string, int|bool>
     */
    private function recordedYear(User $user, iterable $properties, int $year, ?int $projectedDeferred): array
    {
        $summary = $this->taxReturnService->resultSummary($user, $year);
        $fiscalYear = $summary['fiscal_year'];

        $income = ['private_use' => 0, 'rent' => 0];
        foreach ($properties as $property) {
            $own = $this->incomeOf($property, $year);
            $income['private_use'] += $own['private_use'];
            $income['rent'] += $own['rent'];
        }

        $row = [
            'estimated' => false,
            'income' => $summary['gross_income'],
            'expenses' => $summary['expenses'],
            'dep_total' => $summary['depreciation'],
            'capped' => $summary['deducted_depreciation'],
            'deferred' => $summary['deferred_depreciation'],
            'fiscal_result' => $summary['fiscal_result'],
            'rent' => $income['rent'],
        ];

        $usesProjectedDeferred = $projectedDeferred !== null
            && $fiscalYear->status !== FiscalYear::STATUS_CLOSED
            && ! $fiscalYear->hasOpeningBalances()
            && $this->storedExercise($user, $year - 1) === null;

        if ($usesProjectedDeferred) {
            $before = $summary['breakdown']['capping']['result_before_depreciation'];
            $available = $summary['breakdown']['capping']['available'] + $projectedDeferred;
            $row = $this->capped($before, $before - $income['private_use'], $available) + $row;
        }

        return $row;
    }

    /** @return array<string, int|bool> */
    private function estimatedYear(iterable $properties, int $year, int $deferred, string $incomeFactor, string $expenseFactor): array
    {
        $gross = $fees = $privateUse = $rent = $expenses = $loans = $depreciation = 0;

        foreach ($properties as $property) {
            $income = $property->incomes()->whereYear('income_date', $year)->exists()
                ? $this->incomeOf($property, $year)
                : self::scaled($this->incomeOf($property), $incomeFactor);
            $gross += $income['gross'];
            $fees += $income['fees'];
            $privateUse += $income['private_use'];
            $rent += $income['rent'];

            $charges = $property->expenses()->whereYear('expense_date', $year)->exists()
                ? $this->expensesOf($property, $year)
                : self::scaled($this->expensesOf($property), $expenseFactor);
            $expenses += $charges['dedicated'] + $charges['shared_retained'];

            // Échéancier connu d'avance : aucune croissance ne s'y applique.
            $loans += $this->loanService->projectedLoanChargesForYear($property, $year);
            $depreciation += (int) $this->depreciationService->calculateAnnualDepreciation($property, $year)['total'];
        }

        $totalExpenses = $expenses + $fees + $loans;
        $before = $gross - $totalExpenses;

        return $this->capped($before, $before - $privateUse, $depreciation + $deferred) + [
            'estimated' => true,
            'income' => $gross,
            'expenses' => $totalExpenses,
            'dep_total' => $depreciation,
            'rent' => $rent,
        ];
    }

    /** @return array{capped: int, deferred: int, fiscal_result: int} */
    private function capped(int $before, int $ceiling, int $available): array
    {
        $split = FiscalYearService::applyDepreciationCeiling((string) $ceiling, (string) $available);

        return [
            'capped' => (int) $split['deducted'],
            'deferred' => (int) $split['deferred'],
            'fiscal_result' => $before - (int) $split['deducted'],
        ];
    }

    /** @return array{dep_building: int, dep_works: int, dep_furniture: int, dep_acquisition_fees: int} */
    private function depreciationByKind(iterable $properties, int $year): array
    {
        $kinds = ['dep_building' => 0, 'dep_works' => 0, 'dep_furniture' => 0, 'dep_acquisition_fees' => 0];

        foreach ($properties as $property) {
            $dep = $this->depreciationService->calculateAnnualDepreciation($property, $year);
            $kinds['dep_building'] += (int) $dep['building'];
            $kinds['dep_works'] += (int) $dep['works'];
            $kinds['dep_furniture'] += (int) $dep['furniture'];
            $kinds['dep_acquisition_fees'] += (int) $dep['notary'];
        }

        return $kinds;
    }

    /**
     * Recettes d'un bien pour une année, ou en moyenne annuelle sans année. HT pour un bien
     * assujetti à la TVA, comme l'exercice ; `rent` = base du micro-BIC (TTC, hors avantage).
     *
     * @return array{gross: int, fees: int, private_use: int, rent: int}
     */
    private function incomeOf(Property $property, ?int $year = null): array
    {
        $field = $property->isTvaLiable() ? 'amount_ht' : 'amount';
        $query = fn () => $property->incomes()->when($year !== null, fn ($q) => $q->whereYear('income_date', $year));
        $divisor = $year !== null ? 1 : $this->yearsOf($property, 'incomes', 'income_date');

        return array_map(fn ($sum) => intdiv((int) $sum, $divisor), [
            'gross' => $query()->sum($field),
            'fees' => $query()->sum('platform_fee'),
            'private_use' => $query()->where('nature', Income::NATURE_PRIVATE_USE)->sum($field),
            'rent' => $query()->where('nature', '!=', Income::NATURE_PRIVATE_USE)->sum('amount'),
        ]);
    }

    /** @return array{dedicated: int, shared: int, shared_retained: int} */
    private function expensesOf(Property $property, ?int $year = null): array
    {
        $field = $property->isTvaLiable() ? 'amount_ht' : 'amount';
        $divisor = $year !== null ? 1 : $this->yearsOf($property, 'expenses', 'expense_date');
        $sum = fn (bool $dedicated): int => intdiv((int) $property->expenses()
            ->when($year !== null, fn ($q) => $q->whereYear('expense_date', $year))
            ->where('is_dedicated', $dedicated)
            ->sum(Expense::usageAdjustedSql($field)), $divisor);

        $shared = $sum(false);

        return [
            'dedicated' => $sum(true),
            'shared' => $shared,
            'shared_retained' => (int) bcmul((string) $shared, $property->quota_share, 0),
        ];
    }

    private function yearsOf(Property $property, string $relation, string $date): int
    {
        return max(1, (int) $property->$relation()->selectRaw("COUNT(DISTINCT strftime('%Y', {$date})) as y")->value('y'));
    }

    private function storedExercise(User $user, int $year): ?FiscalYear
    {
        return FiscalYear::withoutGlobalScopes()->where('user_id', $user->id)->where('year', $year)->first();
    }

    /** Croissance composée : (1 + taux / 100) puissance le nombre d'années écoulées. */
    private static function growthFactor(float $rate, int $elapsed): string
    {
        $decimal = number_format($rate, 6, '.', '');

        return bcpow(bcadd('1', bcdiv($decimal, '100', 10), 10), (string) $elapsed, 10);
    }

    /** @param  array<string, int>  $amounts @return array<string, int> */
    private static function scaled(array $amounts, string $factor): array
    {
        return array_map(fn (int $cents) => (int) bcmul((string) $cents, $factor, 0), $amounts);
    }

    private static function percentage(int $cents, string $rate): int
    {
        return (int) bcmul((string) $cents, bcdiv($rate, '100', 10), 0);
    }
}
