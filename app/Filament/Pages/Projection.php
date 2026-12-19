<?php

namespace App\Filament\Pages;

use App\Models\Expense;
use App\Models\Income;
use App\Filament\Pages\Concerns\NavigationAware;
use App\Models\Property;
use App\Services\BadgeService;
use App\Services\DepreciationService;
use App\Services\FiscalYearService;
use App\Services\LoanService;
use App\Support\MicroBicRules;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\Computed;
use UnitEnum;

class Projection extends Page
{
    use NavigationAware;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;
    protected static string | UnitEnum | null $navigationGroup = 'Fiscal';
    protected static ?string $navigationLabel = 'Projection';
    protected static ?string $title = 'Projection pluriannuelle';
    protected static ?int $navigationSort = 3;

    protected static function getGuidedNavigationGroup(): string
    {
        return 'Déclaration annuelle';
    }
    protected string $view = 'filament.pages.projection';

    public $startYear = 2026;
    public $projectionYears = 10;
    public $incomeGrowth = 0;
    public $expenseGrowth = 0;

    public function mount(): void
    {
        $this->startYear = (int) (request()->query('year', date('Y')));

        app(BadgeService::class)->evaluate(auth()->user(), 'projection_used');

        // Événement navigateur relayé vers le dataLayer GTM (partials/gtm-head)
        $this->dispatch('analytics', [
            'event' => 'projection_used',
            'years' => max(1, min(15, (int) $this->projectionYears)),
        ]);
    }

    #[Computed]
    public function projectionData(): array
    {
        $properties = Property::all();

        if ($properties->isEmpty()) {
            return ['empty' => true];
        }

        $depService = app(DepreciationService::class);
        $loanService = app(LoanService::class);
        $rows = [];
        $cumulativeDeferred = 0;

        $projectionYears = max(1, min(15, (int) $this->projectionYears));
        $incomeGrowth = (float) $this->incomeGrowth;
        $expenseGrowth = (float) $this->expenseGrowth;

        for ($i = 0; $i < $projectionYears; $i++) {
            $year = $this->startYear + $i;

            $totalDepreciation = 0;
            $depDetails = ['building' => 0, 'works' => 0, 'furniture' => 0];

            foreach ($properties as $property) {
                $dep = $depService->calculateAnnualDepreciation($property, $year);
                $totalDepreciation += (int) $dep['total'];
                $depDetails['building'] += (int) $dep['building'];
                $depDetails['works'] += (int) $dep['works'];
                $depDetails['furniture'] += (int) $dep['furniture'];
            }

            // Estimation recettes et charges (basées sur l'année courante si pas de données)
            $totalIncome = 0;
            // Part de l'avantage en nature (occupation personnelle, OP 3221) dans ces recettes :
            // produit du réel, mais hors plafond de l'art. 39 C et hors micro-BIC.
            $totalPrivateUse = 0;
            $totalExpenses = 0;
            foreach ($properties as $property) {
                $income = $property->incomes()->whereYear('income_date', $year)->sum('amount');
                $privateUse = $property->incomes()->whereYear('income_date', $year)
                    ->where('nature', Income::NATURE_PRIVATE_USE)->sum('amount');
                if ($income == 0 && $i > 0) {
                    // Reprendre les données de la dernière année connue
                    $income = $property->incomes()->sum('amount');
                    $privateUse = $property->incomes()->where('nature', Income::NATURE_PRIVATE_USE)->sum('amount');
                    if ($property->incomes()->count() > 0) {
                        $years = $property->incomes()->selectRaw('COUNT(DISTINCT strftime("%Y", income_date)) as y')->value('y') ?: 1;
                        $income = (int) ($income / $years);
                        $privateUse = (int) ($privateUse / $years);
                    }
                }
                $totalIncome += $income;
                $totalPrivateUse += (int) $privateUse;

                $dedicated = $property->expenses()->whereYear('expense_date', $year)->where('is_dedicated', true)->sum(Expense::usageAdjustedSql('amount'));
                $shared = $property->expenses()->whereYear('expense_date', $year)->where('is_dedicated', false)->sum(Expense::usageAdjustedSql('amount'));
                if ($dedicated == 0 && $shared == 0 && $i > 0) {
                    $dedicated = $property->expenses()->where('is_dedicated', true)->sum(Expense::usageAdjustedSql('amount'));
                    $shared = $property->expenses()->where('is_dedicated', false)->sum(Expense::usageAdjustedSql('amount'));
                    $expYears = $property->expenses()->selectRaw('COUNT(DISTINCT strftime("%Y", expense_date)) as y')->value('y') ?: 1;
                    $dedicated = (int) ($dedicated / $expYears);
                    $shared = (int) ($shared / $expYears);
                }
                $totalExpenses += $dedicated + (int) bcmul((string) $shared, $property->quota_share, 0);

                // Intérêts, assurance emprunteur et frais d'emprunt : des charges au même
                // titre que les autres (issue #11 — jusqu'ici absents de la projection, alors
                // que `FiscalYearService::computeTotals()` les déduit déjà du résultat réel).
                $totalExpenses += $loanService->projectedLoanChargesForYear($property, $year);
            }

            // Croissance composée
            if ($i > 0 && $incomeGrowth != 0) {
                $totalIncome = (int) ($totalIncome * pow(1 + $incomeGrowth / 100, $i));
                $totalPrivateUse = (int) ($totalPrivateUse * pow(1 + $incomeGrowth / 100, $i));
            }
            if ($i > 0 && $expenseGrowth != 0) {
                $totalExpenses = (int) ($totalExpenses * pow(1 + $expenseGrowth / 100, $i));
            }

            // Plafonnement
            $resultBefore = $totalIncome - $totalExpenses;
            $ceiling = $resultBefore - $totalPrivateUse;
            $available = $totalDepreciation + $cumulativeDeferred;

            if ($ceiling <= 0) {
                $capped = 0;
                $cumulativeDeferred = $available;
            } elseif ($available <= $ceiling) {
                $capped = $available;
                $cumulativeDeferred = 0;
            } else {
                $capped = $ceiling;
                $cumulativeDeferred = $available - $capped;
            }

            $fiscalResult = max(0, $resultBefore - $capped);

            // Micro-BIC comparaison : taux centralisés (App\Support\MicroBicRules), pas
            // de 50/30 en dur — ils varient selon l'année (barème triennal).
            $classifiedRate = (float) MicroBicRules::rate(Property::CLASSIFICATION_CLASSIFIED, $year);
            $unclassifiedRate = (float) MicroBicRules::rate(Property::CLASSIFICATION_UNCLASSIFIED, $year);
            $rentIncome = $totalIncome - $totalPrivateUse;
            $microBic50 = (int) ($rentIncome * $classifiedRate / 100);
            $microBic30 = (int) ($rentIncome * (100 - $unclassifiedRate) / 100); // abattement non classé = 100 % - taux imposable

            // Micro-BIC : mêmes règles qu'un dossier individuel pour une indivision (piège P13,
            // simplification du 2026-10-15 — voir App\Support\Indivision).
            $microBic50Available = MicroBicRules::isAvailable(Property::CLASSIFICATION_CLASSIFIED, $year, $rentIncome);
            $microBic30Available = MicroBicRules::isAvailable(Property::CLASSIFICATION_UNCLASSIFIED, $year, $rentIncome);

            $rows[] = [
                'year' => $year,
                'income' => $totalIncome,
                'expenses' => $totalExpenses,
                'dep_building' => $depDetails['building'],
                'dep_works' => $depDetails['works'],
                'dep_furniture' => $depDetails['furniture'],
                'dep_total' => $totalDepreciation,
                'capped' => $capped,
                'deferred' => $cumulativeDeferred,
                'fiscal_result' => $fiscalResult,
                'micro_bic_50' => $microBic50,
                'micro_bic_30' => $microBic30,
                'micro_bic_50_available' => $microBic50Available,
                'micro_bic_30_available' => $microBic30Available,
                'recommended' => ($microBic50Available && $fiscalResult >= $microBic50) ? 'micro_bic' : 'real',
            ];
        }

        // Hypothèses de projection
        $assumptions = $this->buildAssumptions($properties);

        return ['empty' => false, 'rows' => $rows, 'assumptions' => $assumptions];
    }

    private function buildAssumptions($properties): array
    {
        $incomeByYear = [];
        $totalDedicated = 0;
        $totalShared = 0;
        $expYears = 1;
        $componentsDetail = [];
        $worksDetail = [];
        $furnitureDetail = [];
        $propertyInfo = [];

        foreach ($properties as $property) {
            // Revenus par année
            $incomes = $property->incomes()
                ->selectRaw('strftime("%Y", income_date) as year, SUM(amount) as total')
                ->groupByRaw('strftime("%Y", income_date)')
                ->pluck('total', 'year')
                ->toArray();
            foreach ($incomes as $y => $amt) {
                $incomeByYear[$y] = ($incomeByYear[$y] ?? 0) + $amt;
            }

            // Charges moyennes
            $ded = $property->expenses()->where('is_dedicated', true)->sum(Expense::usageAdjustedSql('amount'));
            $sha = $property->expenses()->where('is_dedicated', false)->sum(Expense::usageAdjustedSql('amount'));
            $ey = $property->expenses()->selectRaw('COUNT(DISTINCT strftime("%Y", expense_date)) as y')->value('y') ?: 1;
            $totalDedicated += (int) ($ded / $ey);
            $totalShared += (int) ($sha / $ey);
            $expYears = max($expYears, $ey);

            // Composants immeuble
            foreach ($property->components as $comp) {
                $componentsDetail[] = [
                    'name' => $comp->name,
                    'percentage' => $comp->percentage,
                    'duration' => $comp->duration_years,
                    'annual' => $comp->annual_depreciation,
                ];
            }

            // Travaux
            foreach ($property->works as $work) {
                $annual = $work->annual_depreciation;
                $afterQuota = $work->is_dedicated ? $annual : (int) bcmul((string) $annual, $property->quota_share, 0);
                $worksDetail[] = [
                    'description' => $work->description,
                    'amount' => $work->amount,
                    'duration' => $work->duration_years,
                    'annual' => $annual,
                    'is_dedicated' => $work->is_dedicated,
                    'after_quota' => $afterQuota,
                ];
            }

            // Mobilier
            foreach ($property->furniture as $item) {
                $annual = $item->annual_depreciation;
                $afterQuota = $item->is_dedicated ? $annual : (int) bcmul((string) $annual, $property->quota_share, 0);
                $furnitureDetail[] = [
                    'description' => $item->description,
                    'amount' => $item->amount,
                    'duration' => $item->duration_years,
                    'annual' => $annual,
                    'is_dedicated' => $item->is_dedicated,
                    'after_quota' => $afterQuota,
                ];
            }

            // Info bien
            $propertyInfo[] = [
                'name' => $property->name,
                'market_value' => $property->market_value ?? $property->acquisition_price,
                'land_percentage' => $property->land_percentage,
                'rented_area' => $property->rented_area,
                'total_area' => $property->total_area,
                'quota_share' => $property->quota_share,
                'depreciable_base' => $property->depreciable_base,
            ];
        }

        ksort($incomeByYear);
        $nbYears = count($incomeByYear) ?: 1;
        $totalIncome = array_sum($incomeByYear);
        $avgIncome = (int) ($totalIncome / $nbYears);

        $quotaShare = $properties->first()?->quota_share ?? '0';
        $sharedAfterQuota = (int) bcmul((string) $totalShared, $quotaShare, 0);
        $totalExpenses = $totalDedicated + $sharedAfterQuota;

        $depBuilding = array_sum(array_column($componentsDetail, 'annual'));
        $depWorks = array_sum(array_column($worksDetail, 'after_quota'));
        $depFurniture = array_sum(array_column($furnitureDetail, 'after_quota'));

        return [
            'income' => [
                'by_year' => $incomeByYear,
                'average' => $avgIncome,
            ],
            'expenses' => [
                'dedicated' => $totalDedicated,
                'shared' => $totalShared,
                'shared_after_quota' => $sharedAfterQuota,
                'total' => $totalExpenses,
            ],
            'depreciation' => [
                'components' => $componentsDetail,
                'works' => $worksDetail,
                'furniture' => $furnitureDetail,
                'total_building' => $depBuilding,
                'total_works' => $depWorks,
                'total_furniture' => $depFurniture,
                'grand_total' => $depBuilding + $depWorks + $depFurniture,
            ],
            'properties' => $propertyInfo,
        ];
    }

    private function fmt(int $cents): string
    {
        return number_format($cents / 100, 0, ',', ' ');
    }
}
