<?php

namespace App\Mcp\Tools;

use App\Models\FiscalYear;
use App\Services\DeductedDepreciationService;
use App\Services\FiscalYearService;
use App\Support\DepreciationCap2027;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('Retourne le détail complet d\'un exercice fiscal par son année : résultat fiscal, recettes, charges, amortissements (total, plafonné, reporté), soldes d\'ouverture d\'une reprise de dossier (amortissements différés, déficits par millésime, cumul d\'amortissements de contrôle, provenance), répartition de ce qui est admis en déduction entre réintégrable à la revente / mobilier / non ventilé (issue #33, estimation), TVA, form_data du formulaire 2031/2033, et informations de télétransmission.')]
#[IsReadOnly]
class GetFiscalYear extends Tool
{
    protected string $name = 'get_fiscal_year';

    public function handle(Request $request): Response
    {
        // BelongsToUserScope filtre par user_id automatiquement
        // Un brouillon est rendu aux totaux du jour (ceux de la liasse), pas à ceux du dernier calcul.
        $fy = app(FiscalYearService::class)->withCurrentTotals(
            FiscalYear::where('year', $request->get('year'))->firstOrFail()
        );

        $statusLabels = FiscalYear::statusLabels();

        return Response::json([
            'id'                        => $fy->id,
            'year'                      => $fy->year,
            'status'                    => $fy->status,
            'status_label'              => ($statusLabels[$fy->status] ?? $fy->status),
            'total_income_eur'          => bcdiv((string) $fy->total_income, '100', 2),
            'total_expenses_eur'        => bcdiv((string) $fy->total_expenses, '100', 2),
            'total_depreciation_eur'    => bcdiv((string) $fy->total_depreciation, '100', 2),
            'capped_depreciation_eur'   => bcdiv((string) $fy->capped_depreciation, '100', 2),
            'deferred_depreciation_eur' => bcdiv((string) $fy->deferred_depreciation, '100', 2),
            'previous_deferred_eur'     => bcdiv((string) $fy->previous_deferred, '100', 2),
            'fiscal_result_eur'         => $fy->fiscal_result_euros,
            // Plafond de la loi de finances pour 2027, que le calcul n'applique pas encore.
            'depreciation_cap_warning'  => DepreciationCap2027::concerns((int) $fy->year, (int) $fy->capped_depreciation)
                ? DepreciationCap2027::notice((int) $fy->year)
                : null,
            // Déficits reportables — DISTINCTS des amortissements différés : ils s'imputent sur
            // les seuls bénéfices de même nature des dix années suivantes (CGI art. 156, I-1° ter),
            // là où l'amortissement différé se reporte (art. 39 C, II-3 ; stock de fin 2026 : jusqu'en 2036).
            'deficits'                  => [
                'previous_eur'     => bcdiv((string) $fy->previous_deficit, '100', 2),
                'imputed_eur'      => bcdiv((string) $fy->deficit_imputed, '100', 2),
                'carryforward_eur' => bcdiv((string) $fy->deficit_carryforward, '100', 2),
                'by_vintage'       => array_map(
                    fn (array $vintage) => [
                        'origin_year'   => (int) ($vintage['origin_year'] ?? 0),
                        'opening_eur'   => bcdiv((string) (int) ($vintage['opening'] ?? 0), '100', 2),
                        'imputed_eur'   => bcdiv((string) (int) ($vintage['imputed'] ?? 0), '100', 2),
                        'expired_eur'   => bcdiv((string) (int) ($vintage['expired'] ?? 0), '100', 2),
                        'remaining_eur' => bcdiv((string) (int) ($vintage['remaining'] ?? 0), '100', 2),
                    ],
                    $fy->deficit_detail ?? [],
                ),
            ],
            // Soldes d'ouverture d'un exercice de reprise (dossier repris d'un cabinet).
            // En lecture seule : aucun outil MCP ne les écrit.
            'opening'                   => [
                'is_opening_year'                    => $fy->hasOpeningBalances(),
                'source'                             => $fy->opening_source,
                'source_label'                       => $fy->opening_source
                    ? (FiscalYear::openingSourceLabels()[$fy->opening_source] ?? $fy->opening_source)
                    : null,
                'deferred_depreciation_eur'          => bcdiv((string) $fy->opening_deferred_depreciation, '100', 2),
                'accumulated_depreciation_eur'       => bcdiv((string) $fy->opening_accumulated_depreciation, '100', 2),
                'accumulated_depreciation_is_control' => true,
                'deficits'                           => array_map(
                    fn (array $deficit) => [
                        'origin_year' => (int) ($deficit['origin_year'] ?? 0),
                        'amount_eur'  => bcdiv((string) (int) ($deficit['amount'] ?? 0), '100', 2),
                    ],
                    $fy->opening_deficits ?? [],
                ),
                'deficits_total_eur'                 => bcdiv((string) $fy->openingDeficitsTotal(), '100', 2),
            ],
            'tva'                       => [
                'total_collected_eur'   => bcdiv((string) $fy->total_tva_collected, '100', 2),
                'total_deductible_eur'  => bcdiv((string) $fy->total_tva_deductible, '100', 2),
                'balance_eur'           => bcdiv((string) $fy->tva_balance, '100', 2),
            ],
            // Issue #33 : ce qui est admis en déduction CETTE ANNÉE, réparti entre ce qui
            // sera réintégré dans la plus-value à la revente (immeuble, travaux, frais
            // d'acquisition amortis), ce qui ne le sera jamais (mobilier) et ce dont la
            // composition est inconnue (report d'ouverture d'une reprise). Estimation :
            // aucune instruction BOFiP ne commente encore le III de l'art. 150 VB du CGI.
            'deducted_depreciation'     => $this->deductedDepreciation($fy),
            'form_data'           => $fy->form_data,
            // Dossier d'indivision : répartition du résultat (2031 bis-SD, cadre E), une ligne
            // par indivisaire ; `null` pour un dossier individuel.
            'indivision'          => $this->indivision($fy),
            // La liasse et le FEC ne sont plus conservés sur le disque : plus de chemin à
            // exposer, seulement la date de leur dernière génération.
            'has_pdf'             => $fy->tax_return_generated_at !== null,
            'tax_return_generated_at' => $fy->tax_return_generated_at?->toDateTimeString(),
            'has_fec'             => $fy->fec_generated_at !== null,
            'fec_generated_at'    => $fy->fec_generated_at?->toDateTimeString(),
            'transmitted_at'      => $fy->transmitted_at?->toDateTimeString(),
            'ack_number'          => $fy->ack_number ?? null,
            'created_at'          => $fy->created_at?->toDateTimeString(),
            'updated_at'          => $fy->updated_at?->toDateTimeString(),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'year' => $schema->integer()->description('Année fiscale à récupérer, ex: 2024')->required(),
        ];
    }

    /** @return array<string, mixed> */
    private function deductedDepreciation(FiscalYear $fy): array
    {
        $breakdown = app(DeductedDepreciationService::class)->forFiscalYear($fy);
        $toEur = fn (int $cents) => bcdiv((string) $cents, '100', 2);
        $categoryToEur = fn (array $categories) => [
            'reintegrable_eur' => $toEur($categories['reintegrable']),
            'furniture_eur'    => $toEur($categories['furniture']),
            'unallocated_eur'  => $toEur($categories['unallocated']),
        ];

        return [
            ...$categoryToEur($breakdown['deducted']),
            'from_year'         => $categoryToEur($breakdown['deducted']['from_year']),
            'from_carryforward' => $categoryToEur($breakdown['deducted']['from_carryforward']),
            'carryforward_stock_end' => $categoryToEur($breakdown['stock_end']),
        ];
    }

    private function indivision(FiscalYear $fy): ?array
    {
        $form = app(\App\Services\TaxReturnService::class)->compute2031bis($fy, $fy->user);
        if ($form === null) {
            return null;
        }

        return [
            'complete' => $form['complete'],
            'total_share_percent' => \App\Support\Indivision::basisPointsToPercent($form['total_share_bp']),
            'co_owners' => array_map(fn (array $row) => [
                'name' => $row['name'],
                'share_percent' => \App\Support\Indivision::basisPointsToPercent($row['share_bp']),
                'profit_eur' => $form['complete'] ? bcdiv((string) $row['benefice'], '100', 2) : null,
                'deficit_eur' => $form['complete'] ? bcdiv((string) $row['deficit'], '100', 2) : null,
            ], $form['rows']),
        ];
    }
}
