<?php

namespace App\Mcp\Tools;

use App\Models\Property;
use App\Services\ProjectionService;
use App\Support\DepreciationCap2027;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('Calcule une projection pluriannuelle du résultat fiscal LMNP sur plusieurs années. L\'année en cours, les années passées et les années déjà saisies donnent le résultat de la liasse (estimated = false) ; les autres sont estimées d\'après la moyenne des années saisies (estimated = true). Pour chaque année : recettes brutes, charges (commissions de plateforme et emprunt compris), amortissements (bâti + travaux + mobilier + frais d\'acquisition), plafonnement, report cumulé, résultat fiscal (négatif = déficit) et comparaison micro-BIC. Tous les montants sont en euros.')]
#[IsReadOnly]
class GetProjection extends Tool
{
    protected string $name = 'get_projection';

    public function __construct(
        private ProjectionService $projectionService,
    ) {}

    public function handle(Request $request): Response
    {
        $startYear     = (int) ($request->get('start_year') ?? date('Y'));
        $years         = min((int) ($request->get('years') ?? 5), 15);
        $incomeGrowth  = (float) ($request->get('income_growth') ?? 0);
        $expenseGrowth = (float) ($request->get('expense_growth') ?? 0);

        if ($startYear < 2000 || $startYear > 2099) {
            return Response::error('start_year doit être entre 2000 et 2099.');
        }
        if ($years < 1) {
            return Response::error('years doit être ≥ 1.');
        }

        $properties = Property::all();
        if ($properties->isEmpty()) {
            return Response::json(['empty' => true, 'message' => 'Aucun bien enregistré.']);
        }

        // Même calcul que l'écran Projection (`ProjectionService`) : une année saisie est celle
        // de la liasse, une année `estimated` s'appuie sur la moyenne des années saisies.
        $eur = fn (int $cents) => round($cents / 100, 2);
        $rows = array_map(fn (array $row) => [
            'year'            => $row['year'],
            'estimated'       => $row['estimated'],
            'income_euros'    => $eur($row['income']),
            'expenses_euros'  => $eur($row['expenses']),
            'dep_building_euros'  => $eur($row['dep_building']),
            'dep_works_euros'     => $eur($row['dep_works']),
            'dep_furniture_euros' => $eur($row['dep_furniture']),
            'dep_acquisition_fees_euros' => $eur($row['dep_acquisition_fees']),
            'dep_total_euros'     => $eur($row['dep_total']),
            'capped_euros'    => $eur($row['capped']),
            'deferred_euros'  => $eur($row['deferred']),
            'fiscal_result_euros' => $eur($row['fiscal_result']),
            'micro_bic_50_euros'  => $eur($row['micro_bic_50']),
            'micro_bic_30_euros'  => $eur($row['micro_bic_30']),
            'micro_bic_50_available' => $row['micro_bic_50_available'],
            'micro_bic_30_available' => $row['micro_bic_30_available'],
            'recommended'     => $row['recommended'],
        ], $this->projectionService->rows($request->user(), $startYear, $years, $incomeGrowth, $expenseGrowth));

        return Response::json([
            'empty'         => false,
            'start_year'    => $startYear,
            'years'         => $years,
            'income_growth' => $incomeGrowth,
            'expense_growth' => $expenseGrowth,
            'properties_count' => $properties->count(),
            'rows'          => $rows,
            // Loi de finances pour 2027 : ni le plafond ni la fin du report ne sont encore calculés.
            'depreciation_cap_warning' => DepreciationCap2027::projectionNotice(),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'start_year'     => $schema->integer()->description('Année de départ de la projection (défaut : année courante)'),
            'years'          => $schema->integer()->description('Nombre d\'années à projeter, entre 1 et 15 (défaut : 5)'),
            'income_growth'  => $schema->number()->description('Taux de croissance annuel des revenus en % (ex : 2 pour +2%/an)'),
            'expense_growth' => $schema->number()->description('Taux de croissance annuel des charges en % (ex : 3 pour +3%/an)'),
        ];
    }
}
