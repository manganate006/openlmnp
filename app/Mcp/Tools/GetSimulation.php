<?php

namespace App\Mcp\Tools;

use App\Models\Property;
use App\Models\RentMapIndicator;
use App\Services\DepreciationService;
use App\Services\FiscalYearService;
use App\Services\OpenData\RentMapDiscovery;
use App\Services\OpenData\RentMapSource;
use App\Services\TaxReturnService;
use App\Support\DepreciationCap2027;
use App\Support\SocialContributions;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Auth;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('Compare le régime micro-BIC et le régime réel pour une année donnée. Retourne : revenus bruts, résultats micro-BIC (50% ou 30% selon classement), résultat réel (après charges et amortissements), avantage fiscal, recommandation, et économie d\'impôt estimée pour différentes TMI (sans économie de prélèvements sociaux si le loueur, en courte durée au-delà de 23 000 € de recettes, est soumis aux cotisations sociales : champ social_contributions). Tous les montants sont en euros. Inclut aussi, à titre de simple repère et bien par bien, le loyer de marché d\'une location NON MEUBLÉE (« Carte des loyers » ANIL) quand la commune du bien est connue — jamais utilisé dans le calcul ci-dessus, jamais comparable tel quel à une recette de meublé.')]
#[IsReadOnly]
class GetSimulation extends Tool
{
    protected string $name = 'get_simulation';

    public function __construct(
        private FiscalYearService $fiscalYearService,
        private DepreciationService $depreciationService,
        private TaxReturnService $taxReturnService,
    ) {}

    public function handle(Request $request): Response
    {
        $year      = (int) ($request->get('year') ?? date('Y'));
        $abatement = $request->get('abatement', '50');

        if ($year < 2000 || $year > 2099) {
            return Response::error('year doit être entre 2000 et 2099.');
        }
        if (! in_array($abatement, ['50', '30'])) {
            return Response::error('abatement doit être "50" (longue durée ou meublé de tourisme classé) ou "30" (meublé de tourisme non classé).');
        }

        $user       = Auth::user();
        $properties = Property::all();

        if ($properties->isEmpty()) {
            return Response::json(['empty' => true, 'message' => 'Aucun bien enregistré.']);
        }

        $comparison = $this->fiscalYearService->compareMicroBicVsReal($user, $year, $abatement);

        $depreciationDetails = [];
        foreach ($properties as $property) {
            $dep = $this->depreciationService->calculateAnnualDepreciation($property, $year);
            $depreciationDetails[$property->name] = [
                'building_euros'  => round((int) $dep['building'] / 100, 2),
                'works_euros'     => round((int) $dep['works'] / 100, 2),
                'furniture_euros' => round((int) $dep['furniture'] / 100, 2),
                'total_euros'     => round((int) $dep['total'] / 100, 2),
            ];
        }

        // Charges lues dans la liasse, jamais additionnées ici : HT pour un bien assujetti,
        // commissions, intérêts, assurance et frais d'emprunt compris dans le total.
        $summary = $this->taxReturnService->resultSummary($user, $year);
        $breakdownRows = collect($summary['breakdown']['properties']);
        $totalExpensesDedicated = $breakdownRows->sum(fn (array $row) => $row['expense_totals']['dedicated_242'] + $row['expense_totals']['dedicated_244']);
        $totalExpensesShared = $breakdownRows->sum(fn (array $row) => $row['expense_totals']['shared_retained']);
        $loanCharges = $breakdownRows->sum(fn (array $row) => $row['loans_retained']);

        $advantage = (int) $comparison['advantage'];

        // Repère de marché, jamais mêlé au calcul ci-dessus : voir RentMapSource pour ce que
        // mesure l'indicateur (location NON meublée, charges comprises) et pourquoi il est
        // exposé ici — c'est exactement la même donnée que le simulateur affiche à l'écran,
        // et un assistant qui répond sur ce même écran doit pouvoir la citer sans qu'un
        // second outil MCP soit nécessaire pour une simple lecture.
        $rentBenchmarks = [];
        $rentMapVintage = null;
        $rentMapDatasetUrl = null;
        if (RentMapSource::enabled()) {
            // Millésime RÉELLEMENT en base (le plus récent), jamais RentMapSource::VINTAGE qui
            // n'est qu'un repli de bootstrap — et l'URL de sa page, calculée à partir du slug.
            $rentMapVintage = RentMapIndicator::currentVintage();
            $rentMapDatasetUrl = $rentMapVintage !== null ? RentMapDiscovery::datasetPageUrl($rentMapVintage) : null;

            foreach ($properties as $property) {
                $indicator = RentMapIndicator::forProperty($property);
                if ($indicator === null) {
                    continue;
                }

                $surface = max(0, (int) $property->total_area);
                $rentBenchmarks[$property->name] = [
                    'insee_code' => $property->insee_code,
                    'per_m2_euros' => round($indicator->per_m2_cents / 100, 2),
                    'low_per_m2_euros' => round($indicator->low_per_m2_cents / 100, 2),
                    'high_per_m2_euros' => round($indicator->high_per_m2_cents / 100, 2),
                    'estimated_monthly_euros' => round(($indicator->per_m2_cents * $surface) / 100, 2),
                    'surface_m2' => $surface,
                    'vintage' => $indicator->vintage,
                    'caution' => $indicator->callsForCaution(),
                    'note' => 'Loyer d\'annonce d\'une location NON meublée, charges comprises — repère de marché, PAS une recette de meublé.',
                ];
            }
        }

        $socialContributions = SocialContributions::isSubject((int) $user->id, (int) $year);

        return Response::json([
            'empty'          => false,
            'year'           => $year,
            'abatement'      => $abatement . '%',
            'gross_income_euros'      => round((int) $comparison['gross_income'] / 100, 2),
            'micro_bic_result_euros'  => round((int) $comparison['micro_bic_result'] / 100, 2),
            'real_result_euros'       => round((int) $comparison['real_result'] / 100, 2),
            'advantage_euros'         => round($advantage / 100, 2),
            'recommended'             => $comparison['available'] ? $comparison['recommended'] : 'real',
            'micro_bic_available'     => $comparison['available'],
            'micro_bic_unavailable_reason' => $comparison['unavailable_reason'],
            'expenses_dedicated_euros' => round($totalExpensesDedicated / 100, 2),
            'expenses_shared_euros'    => round($totalExpensesShared / 100, 2),
            'platform_fees_euros'      => round($summary['platform_fees'] / 100, 2),
            'loan_charges_euros'       => round($loanCharges / 100, 2),
            'expenses_total_euros'     => round($summary['expenses'] / 100, 2),
            'deducted_depreciation_euros' => round($summary['deducted_depreciation'] / 100, 2),
            // Plafond de la loi de finances pour 2027, que le calcul n'applique pas encore.
            'depreciation_cap_warning' => DepreciationCap2027::concerns($year, (int) $summary['deducted_depreciation'])
                ? DepreciationCap2027::notice($year)
                : null,
            'depreciation_by_property' => $depreciationDetails,
            'rent_benchmarks' => $rentBenchmarks,
            'rent_map_vintage' => $rentMapVintage,
            'rent_map_dataset_url' => $rentMapDatasetUrl,
            'tax_saving_11pct_euros'  => round((int) bcmul((string) $advantage, '0.11', 0) / 100, 2),
            'tax_saving_30pct_euros'  => round((int) bcmul((string) $advantage, '0.30', 0) / 100, 2),
            'tax_saving_41pct_euros'  => round((int) bcmul((string) $advantage, '0.41', 0) / 100, 2),
            // Loueur de courte durée au-delà de 23 000 € : cotisations sociales, pas de PS (OP 2941).
            'social_contributions'    => $socialContributions,
            'ps_saving_euros'         => $socialContributions ? 0.0 : round((int) bcmul((string) $advantage, '0.186', 0) / 100, 2),
            'social_contributions_notice' => $socialContributions ? SocialContributions::noSocialLeviesNotice() : null,
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'year'      => $schema->integer()->description('Année fiscale à simuler (défaut : année courante)'),
            'abatement' => $schema->string()->description('Abattement micro-BIC : "50" pour une location de longue durée ou un meublé de tourisme classé, "30" pour un meublé de tourisme non classé'),
        ];
    }
}
