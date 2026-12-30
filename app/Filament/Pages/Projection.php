<?php

namespace App\Filament\Pages;

use App\Filament\Pages\Concerns\NavigationAware;
use App\Models\Property;
use App\Services\BadgeService;
use App\Services\ProjectionService;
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

        // Le calcul vit dans `ProjectionService`, partagé avec l'outil MCP `get_projection` :
        // une année saisie y est celle de la liasse, les autres sont estimées.
        $rows = app(ProjectionService::class)->rows(
            auth()->user(),
            (int) $this->startYear,
            max(1, min(15, (int) $this->projectionYears)),
            (float) $this->incomeGrowth,
            (float) $this->expenseGrowth,
        );

        // Hypothèses de projection
        $assumptions = $this->buildAssumptions($properties);

        return ['empty' => false, 'rows' => $rows, 'assumptions' => $assumptions];
    }

    private function buildAssumptions($properties): array
    {
        $incomeByYear = [];
        $totalDedicated = 0;
        $totalShared = 0;
        $sharedAfterQuota = 0;
        $totalFees = 0;
        $projection = app(ProjectionService::class);
        $componentsDetail = [];
        $worksDetail = [];
        $furnitureDetail = [];
        $propertyInfo = [];

        foreach ($properties as $property) {
            // Revenus par année
            $incomes = $property->incomes()
                ->selectRaw('strftime("%Y", income_date) as year, SUM(' . ($property->isTvaLiable() ? 'amount_ht' : 'amount') . ') as total')
                ->groupByRaw('strftime("%Y", income_date)')
                ->pluck('total', 'year')
                ->toArray();
            foreach ($incomes as $y => $amt) {
                $incomeByYear[$y] = ($incomeByYear[$y] ?? 0) + $amt;
            }

            // Charges moyennes
            $averages = $projection->averages($property);
            $totalDedicated += $averages['dedicated'];
            $totalShared += $averages['shared'];
            $sharedAfterQuota += $averages['shared_retained'];
            $totalFees += $averages['fees'];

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

        $totalExpenses = $totalDedicated + $sharedAfterQuota + $totalFees;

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
                'platform_fees' => $totalFees,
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
