<?php

namespace App\Services;

use App\Models\Expense;
use App\Models\FiscalYear;
use App\Models\Furniture;
use App\Models\Income;
use App\Models\Property;
use App\Models\PropertyComponent;
use App\Models\PropertyWork;
use App\Models\User;
use App\Support\MicroBicRules;

/**
 * Service de calcul du résultat fiscal LMNP.
 *
 * Tous les montants sont en centimes.
 * Règle de plafonnement : l'amortissement ne peut pas créer de déficit.
 *   amortissement_déduit = min(amortissement_total, recettes - charges)
 *   excédent reporté indéfiniment
 */
class FiscalYearService
{
    public function __construct(
        private DepreciationService $depreciationService,
        private AccountingEntryService $accountingEntryService,
        private LoanService $loanService = new LoanService(),
    ) {}

    /**
     * Calcule et met à jour un exercice fiscal.
     *
     * @param  bool  $force  Forcer le recalcul même si l'exercice est clôturé (utilisé pour le recalcul en cascade)
     *
     * @throws \RuntimeException si l'exercice est clôturé et $force est false
     */
    public function calculate(FiscalYear $fiscalYear, bool $force = false): FiscalYear
    {
        if ($fiscalYear->status === FiscalYear::STATUS_CLOSED && ! $force) {
            throw new \RuntimeException(
                'L\'exercice ' . $fiscalYear->year . ' est clôturé. Rouvrez-le avant de le recalculer.'
            );
        }

        $fiscalYear->update($this->computeTotals($fiscalYear));

        // 7. Générer les écritures comptables (pour le FEC)
        $this->accountingEntryService->generateForFiscalYear($fiscalYear);

        // 8. Recalcul en cascade : si N+1 existe et que son previous_deferred est désynchronisé
        $this->cascadeRecalculate($fiscalYear);

        return $fiscalYear->refresh();
    }

    /**
     * Calcule les totaux d'un exercice SANS rien écrire.
     *
     * Extrait de `calculate()` pour que `openlmnp:repair-orphan-fiscal-years` puisse
     * comparer ce qui est stocké à ce qu'un recalcul donnerait : un mode « rapport » qui
     * persisterait au passage corrigerait ce qu'il prétend seulement décrire.
     *
     * @return array<string, mixed> Les colonnes dérivées, en centimes (sauf `deficit_detail`,
     *                               tableau du stock de déficits par millésime)
     */
    public function computeTotals(FiscalYear $fiscalYear): array
    {
        $user = $fiscalYear->user;
        $year = $fiscalYear->year;
        $properties = Property::withoutGlobalScopes()->where('user_id', $user->id)->get();

        // 1. Total des recettes (loyers nets = montant - commission plateforme)
        // Pour les biens TVA-liable, on utilise amount_ht (la TVA collectée est un pass-through)
        //
        // L'avantage en nature (occupation personnelle, art. 38 CGI, OP 3221) est un PRODUIT
        // comme un autre : il entre dans $totalIncome au même titre qu'un loyer (la méthode
        // admise — BOI-BIC-CHAMP-40-20 § 59 — maintient charges et amortissements déduits à
        // 100 % et retient en produit la valeur locative des périodes d'usage privé). Il est
        // seulement isolé dans $totalPrivateUseIncome pour le plafonnement de l'art. 39 C
        // ci-dessous (point 5).
        $totalIncome = '0';
        $totalPrivateUseIncome = '0';
        $totalTvaCollected = '0';
        foreach ($properties as $property) {
            $amountField = $property->isTvaLiable() ? 'amount_ht' : 'amount';
            $propertyIncome = $property->incomes()
                ->whereYear('income_date', $year)
                ->selectRaw("SUM({$amountField}) - SUM(platform_fee) as net_income")
                ->value('net_income');
            $totalIncome = bcadd($totalIncome, (string) ($propertyIncome ?? 0), 0);

            $propertyPrivateUseIncome = $property->incomes()
                ->whereYear('income_date', $year)
                ->where('nature', Income::NATURE_PRIVATE_USE)
                ->sum($amountField);
            $totalPrivateUseIncome = bcadd($totalPrivateUseIncome, (string) $propertyPrivateUseIncome, 0);

            // TVA collectée
            if ($property->isTvaLiable()) {
                $tvaCollected = $property->incomes()
                    ->whereYear('income_date', $year)
                    ->sum('tva_collected');
                $totalTvaCollected = bcadd($totalTvaCollected, (string) $tvaCollected, 0);
            }
        }

        // 2. Total des charges (avec application quote-part)
        // Pour les biens TVA-liable, on utilise amount_ht (la TVA est récupérée séparément)
        $totalExpenses = '0';
        $totalTvaDeductible = '0';
        foreach ($properties as $property) {
            $amountField = $property->isTvaLiable() ? 'amount_ht' : 'amount';

            // Charges 100% dédiées
            $dedicated = $property->expenses()
                ->whereYear('expense_date', $year)
                ->where('is_dedicated', true)
                ->sum(Expense::usageAdjustedSql($amountField));
            $totalExpenses = bcadd($totalExpenses, (string) $dedicated, 0);

            // Charges au prorata
            $shared = $property->expenses()
                ->whereYear('expense_date', $year)
                ->where('is_dedicated', false)
                ->sum(Expense::usageAdjustedSql($amountField));
            $sharedProrata = bcmul((string) $shared, $property->quota_share, 0);
            $totalExpenses = bcadd($totalExpenses, $sharedProrata, 0);

            // TVA déductible sur charges
            if ($property->isTvaLiable()) {
                $dedicatedTva = $property->expenses()
                    ->whereYear('expense_date', $year)
                    ->where('is_dedicated', true)
                    ->sum(Expense::usageAdjustedSql('amount_tva'));
                $totalTvaDeductible = bcadd($totalTvaDeductible, (string) $dedicatedTva, 0);

                $sharedTva = $property->expenses()
                    ->whereYear('expense_date', $year)
                    ->where('is_dedicated', false)
                    ->sum(Expense::usageAdjustedSql('amount_tva'));
                $sharedTvaProrata = bcmul((string) $sharedTva, $property->quota_share, 0);
                $totalTvaDeductible = bcadd($totalTvaDeductible, $sharedTvaProrata, 0);

                // TVA déductible sur travaux
                $worksTva = $property->works()
                    ->sum('amount_tva');
                $totalTvaDeductible = bcadd($totalTvaDeductible, (string) $worksTva, 0);

                // TVA déductible sur mobilier
                $furnitureTva = $property->furniture()
                    ->sum('amount_tva');
                $totalTvaDeductible = bcadd($totalTvaDeductible, (string) $furnitureTva, 0);
            }

            // Intérêts d'emprunt (quote-part, sauf emprunt dédié) — pas de TVA sur les intérêts
            // Bornés à la mise en location d'un bien occupé à titre privé avant (issue #27,
            // LoanService::deductiblePaymentsForYear()).
            foreach ($property->loans as $loan) {
                $charges = $this->loanService->financialChargesForYear($loan, $year);
                $interestProrata = $loan->prorate($charges['interest'], $property->quota_share);
                $totalExpenses = bcadd($totalExpenses, $interestProrata, 0);

                // Assurance emprunteur (quote-part, sauf emprunt dédié)
                $insuranceProrata = $loan->prorate($charges['insurance'], $property->quota_share);
                $totalExpenses = bcadd($totalExpenses, $insuranceProrata, 0);

                // Frais d'emprunt (art. 39-1-1° quater CGI) : la fraction déduite cette
                // année — en totalité en déduction immédiate, une fraction linéaire en
                // étalement (LoanService::feesForYear()). C'est une « autre charge »,
                // jamais un amortissement : elle s'ajoute ici, PAS à $totalDepreciation
                // plus bas, et échappe donc au plafonnement de l'art. 39 C.
                $yearlyFees = $this->loanService->feesForYear($loan, $year)['deducted'];
                $feesProrata = $loan->prorate($yearlyFees, $property->quota_share);
                $totalExpenses = bcadd($totalExpenses, $feesProrata, 0);
            }
        }

        // 3. Total des amortissements
        $totalDepreciation = '0';
        foreach ($properties as $property) {
            $depreciation = $this->depreciationService->calculateAnnualDepreciation($property, $year);
            $totalDepreciation = bcadd($totalDepreciation, $depreciation['total'], 0);
        }

        // 4. Report d'amortissements différés N-1, ou solde d'ouverture d'une reprise
        $previousYear = FiscalYear::withoutGlobalScopes()
            ->where('user_id', $user->id)
            ->where('year', $year - 1)
            ->first();
        $carriedForward = $this->carriedForwardDeferred($fiscalYear, $previousYear);

        // 5. Plafonnement de l'amortissement (art. 39 C, II du CGI : « dans la limite du
        // loyer acquis diminué des autres charges »). L'amortissement ne peut pas créer de
        // déficit. Limite = recettes - charges (hors amortissements)
        //
        // ⚠️ L'avantage en nature n'est pas un LOYER ACQUIS d'un locataire (OP 3221, lecture
        // prudente retenue par Jérémie) : le plafond s'apprécie donc SANS lui, sur
        // $resultBeforeDepreciationForCeiling plutôt que sur le résultat complet. L'éventuel
        // excédent de dotation reste reportable (39 C, II-3) — rien n'est perdu, seulement
        // différé un peu plus largement qu'un calcul qui aurait inclus l'avantage. Le résultat
        // fiscal final (étape 6), lui, retient bien l'avantage en totalité.
        $resultBeforeDepreciation = bcsub($totalIncome, $totalExpenses, 0);
        $resultBeforeDepreciationForCeiling = bcsub(
            bcsub($totalIncome, $totalPrivateUseIncome, 0),
            $totalExpenses,
            0
        );
        $totalAvailableDepreciation = bcadd($totalDepreciation, $carriedForward, 0);

        ['deducted' => $cappedDepreciation, 'deferred' => $deferredDepreciation]
            = self::applyDepreciationCeiling($resultBeforeDepreciationForCeiling, $totalAvailableDepreciation);

        // 6. Résultat fiscal — reprend le résultat COMPLET (avantage en nature compris, comme
        // un loyer) duquel se déduit l'amortissement retenu à l'étape précédente.
        $fiscalResult = bcsub($resultBeforeDepreciation, $cappedDepreciation, 0);

        // 7. Déficits reportables — APRÈS l'amortissement, jamais avant (cf. computeDeficits)
        $deficits = $this->computeDeficits($fiscalYear, $previousYear, $year, $fiscalResult);

        // 8. Calcul TVA
        $tvaBalance = bcsub($totalTvaCollected, $totalTvaDeductible, 0);

        return [
            'total_income'                  => (int) $totalIncome,
            'total_expenses'                => (int) $totalExpenses,
            'total_depreciation'            => (int) $totalDepreciation,
            'capped_depreciation'           => (int) $cappedDepreciation,
            'deferred_depreciation'         => (int) $deferredDepreciation,
            'previous_deferred'             => (int) $carriedForward,
            'previous_deficit'              => $deficits['previous_deficit'],
            'deficit_imputed'               => $deficits['deficit_imputed'],
            'deficit_carryforward'          => $deficits['deficit_carryforward'],
            'deficit_detail'                => $deficits['deficit_detail'],
            'fiscal_result'                 => (int) $fiscalResult,
            'total_tva_collected'           => (int) $totalTvaCollected,
            'total_tva_deductible'          => (int) $totalTvaDeductible,
            'tva_balance'                   => (int) $tvaBalance,
        ];
    }

    /**
     * Plafond de l'art. 39 C, II du CGI, règle unique (exercice et projection) : l'amortissement
     * se déduit dans la limite du résultat avant amortissement (hors avantage en nature),
     * l'excédent est différé. Montants en centimes.
     *
     * @return array{deducted: string, deferred: string}
     */
    public static function applyDepreciationCeiling(string $ceiling, string $available): array
    {
        if (bccomp($ceiling, '0', 0) <= 0) {
            // Résultat (hors avantage) déjà négatif : aucun amortissement déduit, tout est différé
            return ['deducted' => '0', 'deferred' => $available];
        }

        $deducted = bccomp($available, $ceiling, 0) <= 0 ? $available : $ceiling;

        return ['deducted' => $deducted, 'deferred' => bcsub($available, $deducted, 0)];
    }

    /**
     * Report d'amortissements différés à retenir pour un exercice.
     *
     * Règle : l'exercice N-1 réellement tenu dans l'application fait foi ; à défaut, le solde
     * d'ouverture saisi depuis la liasse du cabinet (reprise de dossier) prend le relais.
     *
     * ⚠️ Le cas qui coûte cher : N-1 EXISTE mais n'a AUCUNE donnée (brouillon créé par erreur,
     * exercice ouvert puis jamais alimenté). Son `deferred_depreciation = 0` n'est pas un report
     * calculé, c'est l'absence de calcul — le laisser gagner effacerait en silence un report de
     * 12 000 € que l'utilisateur a pris la peine de saisir. Dans ce cas seulement, et seulement
     * si un solde d'ouverture a été saisi, le solde d'ouverture l'emporte. La situation est
     * signalée par `openingBalanceWarning()`, qu'affichent la création d'exercice et l'écran
     * de contrôle de reprise.
     */
    private function carriedForwardDeferred(FiscalYear $fiscalYear, ?FiscalYear $previousYear): string
    {
        return $this->previousYearIsUsable($fiscalYear, $previousYear)
            ? (string) (int) $previousYear->deferred_depreciation
            : (string) (int) $fiscalYear->opening_deferred_depreciation;
    }

    /**
     * L'exercice N-1 en base peut-il servir de source de report ?
     *
     * Non dans un seul cas, mais celui qui coûte cher : il existe, il est VIDE, et l'exercice
     * courant porte des soldes d'ouverture. Ce sont alors les soldes d'ouverture qui font foi
     * (voir `carriedForwardDeferred()`), pour les amortissements différés comme pour les déficits.
     *
     * Publique : `App\Services\DeductedDepreciationService` (issue #33) rejoue la même chaîne
     * d'exercices pour reconstituer la composition des reports, et doit trancher exactement
     * cette même question — une copie aurait pu diverger du présent service au premier correctif.
     */
    public function previousYearIsUsable(FiscalYear $fiscalYear, ?FiscalYear $previousYear): bool
    {
        if ($previousYear === null) {
            return false;
        }

        return ! ($fiscalYear->hasOpeningBalances() && $previousYear->hasNoComputedData());
    }

    /**
     * Suivi des déficits reportables de l'exercice, par millésime (centimes).
     *
     * ORDRE D'IMPUTATION — sourcé, pas deviné. Les amortissements différés s'imputent D'ABORD,
     * les déficits antérieurs ENSUITE :
     *
     *  - la reprise d'un amortissement dont la déduction avait été écartée par le 2 du II de
     *    l'article 39 C du CGI est une déduction DU RÉSULTAT DE L'EXERCICE (CGI art. 39 C, II-3 ;
     *    BOI-BIC-AMT-20-40-10-30 § 1 et § 10 : cette fraction « peut être déduite du résultat des
     *    exercices suivants, en sus de l'annuité normale ») — elle intervient donc dans la
     *    détermination même du résultat BIC ;
     *  - le déficit antérieur, lui, s'impute sur un résultat DÉJÀ DÉTERMINÉ : le 1° ter du I de
     *    l'article 156 « [a] trait aux seules modalités de détermination du revenu net global »,
     *    le calcul du résultat BIC restant régi par les articles 38 et suivants
     *    (BOI-BIC-DEF-20-10 § 70) ;
     *  - le Conseil d'État l'a jugé explicitement : « un déficit ne peut s'imputer que sur le
     *    bénéfice net de l'exercice sur lequel il est reporté, ce bénéfice ayant préalablement
     *    été établi, après déduction de toutes charges, dont les amortissements »
     *    (CE, 10 avril 2015, n° 369667, publié au recueil Lebon).
     *
     * L'ordre est donc mécanique dans ce service : `$fiscalResult` arrive ici APRÈS plafonnement
     * et déduction des amortissements (étapes 5 et 6), et les déficits ne mordent que sur ce qu'il
     * en reste. Corollaire à ne pas perdre de vue : tant qu'il reste du stock d'amortissement
     * différé, le plafonnement ramène le résultat à 0 — aucun déficit antérieur n'est consommé
     * cette année-là, alors que son délai de dix ans continue de courir.
     *
     * DURÉE : un déficit LMNP ne s'impute que sur les bénéfices de même nature des DIX années
     * suivantes (CGI art. 156, I-1° ter ; BOI-BIC-CHAMP-40-20 § 250, BOI-BIC-DEF-20-20 § 120),
     * le millésime le plus ancien d'abord (BOI-BIC-DEF-20-10 § 50). L'amortissement différé, lui,
     * n'est enfermé dans aucun délai (art. 39 C, II-3) : les deux stocks ne se gèrent pas pareil.
     *
     * @param  string  $fiscalResult  Résultat fiscal de l'exercice, en centimes, avant imputation
     * @return array{previous_deficit: int, deficit_imputed: int, deficit_carryforward: int, deficit_detail: array}
     */
    private function computeDeficits(
        FiscalYear $fiscalYear,
        ?FiscalYear $previousYear,
        int $year,
        string $fiscalResult,
    ): array {
        $incoming = $this->previousYearIsUsable($fiscalYear, $previousYear)
            ? self::normalizeDeficitVintages($previousYear->deficit_detail)
            : self::normalizeDeficitVintages($fiscalYear->opening_deficits);

        $rows = [];
        $previousDeficit = '0';

        foreach ($incoming as $vintage) {
            $rows[] = [
                'origin_year' => $vintage['origin_year'],
                'opening'     => $vintage['remaining'],
                'imputed'     => 0,
                'expired'     => 0,
                'remaining'   => $vintage['remaining'],
            ];
            $previousDeficit = bcadd($previousDeficit, (string) $vintage['remaining'], 0);
        }

        // 1. Péremption : un déficit né en N n'est imputable que jusqu'en N+10 inclus.
        foreach ($rows as $index => $row) {
            if ($year > $row['origin_year'] + FiscalYear::DEFICIT_CARRYFORWARD_YEARS) {
                $rows[$index]['expired'] = $row['remaining'];
                $rows[$index]['remaining'] = 0;
            }
        }

        // 2. Imputation sur le bénéfice, du millésime le plus ancien au plus récent.
        $available = bccomp($fiscalResult, '0', 0) > 0 ? $fiscalResult : '0';
        $imputed = '0';

        foreach ($rows as $index => $row) {
            if (bccomp($available, '0', 0) <= 0 || $row['remaining'] <= 0) {
                continue;
            }

            $take = bccomp((string) $row['remaining'], $available, 0) <= 0
                ? (string) $row['remaining']
                : $available;

            $rows[$index]['imputed'] = (int) $take;
            $rows[$index]['remaining'] = (int) bcsub((string) $row['remaining'], $take, 0);
            $available = bcsub($available, $take, 0);
            $imputed = bcadd($imputed, $take, 0);
        }

        // 3. Déficit de l'exercice : nouveau millésime, jamais imputable sur lui-même.
        if (bccomp($fiscalResult, '0', 0) < 0) {
            $rows[] = [
                'origin_year' => $year,
                'opening'     => 0,
                'imputed'     => 0,
                'expired'     => 0,
                'remaining'   => (int) bcmul($fiscalResult, '-1', 0),
            ];
        }

        $carryForward = '0';
        foreach ($rows as $row) {
            $carryForward = bcadd($carryForward, (string) $row['remaining'], 0);
        }

        // Un millésime sans rien à dire ne mérite pas d'être conservé.
        $detail = array_values(array_filter(
            $rows,
            fn (array $row) => $row['opening'] > 0 || $row['remaining'] > 0 || $row['expired'] > 0,
        ));

        return [
            'previous_deficit'     => (int) $previousDeficit,
            'deficit_imputed'      => (int) $imputed,
            'deficit_carryforward' => (int) $carryForward,
            'deficit_detail'       => $detail,
        ];
    }

    /**
     * Ramène un stock de déficits à une liste ordonnée `[origin_year, remaining]`.
     *
     * Accepte les deux formes en circulation : celle des soldes d'ouverture recopiés d'une liasse
     * (`amount`) et celle du détail calculé d'un exercice (`remaining`). Les millésimes soldés ou
     * périmés disparaissent, les doublons de millésime sont fusionnés.
     *
     * @return array<int, array{origin_year: int, remaining: int}>
     */
    public static function normalizeDeficitVintages(?array $vintages): array
    {
        $byYear = [];

        foreach ($vintages ?? [] as $vintage) {
            if (! is_array($vintage)) {
                continue;
            }

            $originYear = (int) ($vintage['origin_year'] ?? 0);
            $amount = (int) ($vintage['remaining'] ?? $vintage['amount'] ?? 0);

            if ($originYear <= 0 || $amount <= 0) {
                continue;
            }

            $byYear[$originYear] = ($byYear[$originYear] ?? 0) + $amount;
        }

        ksort($byYear);

        $normalized = [];
        foreach ($byYear as $originYear => $amount) {
            $normalized[] = ['origin_year' => $originYear, 'remaining' => $amount];
        }

        return $normalized;
    }

    /**
     * Alerte lorsqu'un solde d'ouverture cohabite avec un exercice N-1 vide.
     *
     * Prend l'année et les montants plutôt qu'un `FiscalYear` : l'assistant de reprise a besoin
     * de ce contrôle AVANT que l'exercice n'existe.
     *
     * @param  int  $openingDeferred  ARD d'ouverture, en centimes
     * @param  int  $openingDeficits  total des déficits d'ouverture, en centimes
     */
    public function emptyPreviousYearWarning(
        User $user,
        int $year,
        int $openingDeferred,
        int $openingDeficits = 0,
    ): ?string {
        if ($openingDeferred <= 0 && $openingDeficits <= 0) {
            return null;
        }

        $previousYear = FiscalYear::withoutGlobalScopes()
            ->where('user_id', $user->id)
            ->where('year', $year - 1)
            ->first();

        if ($previousYear === null || ! $previousYear->hasNoComputedData()) {
            return null;
        }

        return 'L\'exercice ' . ($year - 1) . ' existe mais ne contient aucune donnée. '
            . 'Tant qu\'il reste en l\'état, c\'est lui qui devrait fournir le report de '
            . $year . ' — et il vaut 0 €. Vos soldes d\'ouverture sont donc conservés, '
            . 'mais l\'exercice ' . ($year - 1) . ' doit être supprimé ou complété pour que '
            . 'la chaîne soit juste.';
    }

    /** Même contrôle, pour un exercice déjà enregistré. */
    public function openingBalanceWarning(FiscalYear $fiscalYear): ?string
    {
        return $this->emptyPreviousYearWarning(
            $fiscalYear->user,
            $fiscalYear->year,
            (int) $fiscalYear->opening_deferred_depreciation,
            $fiscalYear->openingDeficitsTotal(),
        );
    }

    /**
     * Recalcule en cascade les exercices N+1, N+2... si leur report est désynchronisé.
     */
    private function cascadeRecalculate(FiscalYear $fiscalYear): void
    {
        $nextYear = FiscalYear::withoutGlobalScopes()
            ->where('user_id', $fiscalYear->user_id)
            ->where('year', $fiscalYear->year + 1)
            ->first();

        if (! $nextYear) {
            return;
        }

        // Les deux stocks se propagent d'un exercice au suivant, et rien ne les rafraîchit seul.
        $deferredOutOfSync = (int) $nextYear->previous_deferred !== (int) $fiscalYear->deferred_depreciation;
        $deficitOutOfSync = (int) $nextYear->previous_deficit !== (int) $fiscalYear->deficit_carryforward;

        // Un écart d'amortissement différé rouvre N+1 même clôturé : c'était déjà le cas, et la
        // chaîne de report ne supporte pas le trou. Un écart de DÉFICIT, lui, ne rouvre pas un
        // exercice clôturé : il porte une déclaration déposée, et le suivi de déficits vient
        // seulement d'apparaître. `openlmnp:repair-deficits` le signale et le reconstitue à la
        // demande, sans toucher au résultat déclaré.
        if ($deferredOutOfSync || ($deficitOutOfSync && $nextYear->status !== FiscalYear::STATUS_CLOSED)) {
            // Recalcul de N+1 avec force=true (qui déclenchera récursivement N+2, etc.)
            $this->calculate($nextYear, force: true);
        }
    }

    /**
     * Crée ou récupère l'exercice fiscal pour une année et le calcule.
     *
     * Un exercice clôturé est retourné tel quel, sans recalcul : ses totaux
     * sont figés par la clôture et font foi.
     */
    /**
     * L'exercice tel qu'un recalcul le donnerait, SANS rien écrire.
     *
     * Pour les outils de consultation (MCP « compute_fiscal_year », comparaison
     * micro-BIC, simulation) : ils passaient par `getOrCreate()`, qui crée l'exercice,
     * réécrit ses totaux et ses écritures et recalcule l'exercice suivant — même
     * clôturé (GHSA-j4gm-g8m8-93x2, point 9). Un exercice clôturé est rendu tel quel,
     * ses totaux faisant foi ; sinon on part de la ligne existante (ou d'une ligne
     * neuve jamais enregistrée) et on y pose les totaux calculés.
     */
    public function preview(User $user, int $year): FiscalYear
    {
        $fiscalYear = FiscalYear::withoutGlobalScopes()
            ->where('user_id', $user->id)
            ->where('year', $year)
            ->first();

        if ($fiscalYear?->status === FiscalYear::STATUS_CLOSED) {
            return $fiscalYear;
        }

        $fiscalYear ??= new FiscalYear([
            'user_id' => $user->id,
            'year' => $year,
            'status' => FiscalYear::STATUS_DRAFT,
        ]);
        $fiscalYear->setRelation('user', $user);

        return $fiscalYear->fill($this->computeTotals($fiscalYear));
    }

    /**
     * Copie d'un exercice enregistré, aux totaux du jour, SANS rien écrire.
     *
     * Rien ne recalcule un brouillon quand une recette ou une charge change : ses colonnes
     * gardent le dernier calcul, alors que la liasse, elle, recalcule. Tout écran ou outil qui
     * AFFICHE les totaux d'un exercice passe par ici (ou par `preview()`), jamais par les
     * colonnes. Un exercice clôturé est rendu tel quel : ses totaux font foi.
     */
    public function withCurrentTotals(FiscalYear $fiscalYear): FiscalYear
    {
        if ($fiscalYear->status === FiscalYear::STATUS_CLOSED) {
            return $fiscalYear;
        }

        return (clone $fiscalYear)->fill($this->computeTotals($fiscalYear));
    }

    public function getOrCreate(User $user, int $year): FiscalYear
    {
        $fiscalYear = FiscalYear::withoutGlobalScopes()
            ->firstOrCreate(
                ['user_id' => $user->id, 'year' => $year],
                ['status' => FiscalYear::STATUS_DRAFT]
            );

        if ($fiscalYear->status === FiscalYear::STATUS_CLOSED) {
            return $fiscalYear;
        }

        return $this->calculate($fiscalYear);
    }

    /**
     * Recalcule les exercices en BROUILLON d'un utilisateur, du plus ancien au plus récent.
     *
     * Appelée à la suppression d'un bien (`Property::booted()`) : les totaux d'un exercice
     * sont dérivés des biens au moment du calcul, et rien ne les rafraîchit quand la source
     * disparaît. Prend un identifiant plutôt qu'un `User` : à ce moment-là on ne tient que
     * la clé étrangère du bien supprimé.
     *
     * Les exercices clôturés sont laissés tels quels — ils portent ce qui a été déclaré.
     * Le recalcul des brouillons met tout de même à jour les reports d'amortissement en
     * aval, `calculate()` propageant `previous_deferred` de proche en proche.
     *
     * @return int Nombre d'exercices recalculés
     */
    public function recalculateDrafts(int $userId): int
    {
        $drafts = FiscalYear::withoutGlobalScopes()
            ->where('user_id', $userId)
            ->where('status', FiscalYear::STATUS_DRAFT)
            ->orderBy('year')
            ->get();

        foreach ($drafts as $draft) {
            $this->calculate($draft);
        }

        return $drafts->count();
    }

    /**
     * Recalcule tous les exercices d'un utilisateur dans l'ordre chronologique.
     *
     * @return int Nombre d'exercices recalculés
     */
    public function recalculateChain(User $user): int
    {
        $fiscalYears = FiscalYear::withoutGlobalScopes()
            ->where('user_id', $user->id)
            ->orderBy('year')
            ->get();

        $count = 0;
        foreach ($fiscalYears as $fy) {
            $this->calculate($fy, force: true);
            $count++;
        }

        return $count;
    }

    /**
     * Première année de données de l'utilisateur : minimum entre la date
     * d'acquisition / de mise en location des biens et la première
     * recette ou charge saisie. Année courante à défaut de données.
     */
    public function firstDataYear(User $user): int
    {
        $propertyIds = Property::withoutGlobalScopes()
            ->where('user_id', $user->id)
            ->pluck('id');

        $dates = array_filter([
            Property::withoutGlobalScopes()->where('user_id', $user->id)->min('acquisition_date'),
            Property::withoutGlobalScopes()->where('user_id', $user->id)->min('rental_start_date'),
            Income::withoutGlobalScopes()->whereIn('property_id', $propertyIds)->min('income_date'),
            Expense::withoutGlobalScopes()->whereIn('property_id', $propertyIds)->min('expense_date'),
        ]);

        if ($dates === []) {
            return (int) date('Y');
        }

        return (int) substr(min($dates), 0, 4);
    }

    /**
     * Première année d'activité LMNP : minimum entre la mise en location
     * et la première recette ou charge saisie. C'est l'ancre de la chaîne
     * d'exercices (les amortissements ne démarrent qu'à l'activité,
     * contrairement à firstDataYear qui inclut l'année d'acquisition).
     */
    public function firstActivityYear(User $user): int
    {
        $propertyIds = Property::withoutGlobalScopes()
            ->where('user_id', $user->id)
            ->pluck('id');

        $dates = array_filter([
            Property::withoutGlobalScopes()->where('user_id', $user->id)->min('rental_start_date'),
            Income::withoutGlobalScopes()->whereIn('property_id', $propertyIds)->min('income_date'),
            Expense::withoutGlobalScopes()->whereIn('property_id', $propertyIds)->min('expense_date'),
        ]);

        if ($dates === []) {
            return $this->firstDataYear($user);
        }

        return (int) substr(min($dates), 0, 4);
    }

    /**
     * Message d'erreur si l'exercice $year ne peut pas être créé faute de
     * prédécesseur, null si la création est autorisée.
     *
     * Tout exercice antérieur ou égal à la première année d'activité peut
     * être créé sans N-1 : le report d'amortissements vaut alors 0.
     * Sans amortissement actif, la chaîne n'est pas indispensable non plus.
     *
     * Un exercice de REPRISE ne se voit pas non plus opposer l'absence de N-1 : c'est
     * précisément le cas d'usage de quelqu'un qui arrive d'un cabinet et n'a aucun
     * exercice antérieur dans l'application. Son report vient de ses soldes d'ouverture.
     *
     * @param  bool  $hasOpeningBalances  L'exercice porte (ou portera) des soldes d'ouverture
     */
    public function missingPreviousYearError(User $user, int $year, bool $hasOpeningBalances = false): ?string
    {
        if ($hasOpeningBalances) {
            return null;
        }

        $previousExists = FiscalYear::withoutGlobalScopes()
            ->where('user_id', $user->id)
            ->where('year', $year - 1)
            ->exists();

        if ($previousExists || $year <= $this->firstActivityYear($user)) {
            return null;
        }

        $propertyIds = Property::withoutGlobalScopes()
            ->where('user_id', $user->id)
            ->pluck('id');

        $hasDepreciation = PropertyComponent::withoutGlobalScopes()->whereIn('property_id', $propertyIds)->exists()
            || PropertyWork::withoutGlobalScopes()->whereIn('property_id', $propertyIds)->exists()
            || Furniture::withoutGlobalScopes()->whereIn('property_id', $propertyIds)->exists();

        if (! $hasDepreciation) {
            return null;
        }

        return 'L\'exercice ' . ($year - 1) . ' n\'existe pas. Créez-le d\'abord pour reporter correctement les amortissements différés.';
    }

    /**
     * Année proposée par défaut dans l'assistant de clôture : premier
     * exercice manquant de la chaîne, entre le début de la chaîne
     * existante (à défaut la première année d'activité) et N-1.
     *
     * S'il n'en manque aucun, le brouillon le plus récent : un exercice N déjà ouvert
     * était ignoré au profit de N-1, y compris quand l'activité ne commence qu'en N. Sans
     * brouillon, N-1, jamais une année antérieure au début de la chaîne.
     *
     * Après une reprise, la chaîne démarre à l'exercice qui porte les soldes
     * d'ouverture (celui qui suit la dernière liasse du cabinet) : on propose
     * le premier exercice non clôturé à partir de lui, même déjà enregistré
     * en brouillon. Les années antérieures sont couvertes par la reprise et ne
     * sont jamais proposées. Sans ce cas, une reprise sur l'année en cours
     * laissait la boucle vide et proposait N-1, l'année déclarée par le cabinet.
     */
    public function nextYearToCreate(User $user): int
    {
        $currentYear = (int) date('Y');

        $repriseYear = FiscalYear::withoutGlobalScopes()
            ->where('user_id', $user->id)
            ->orderByDesc('year')
            ->get()
            ->first(fn (FiscalYear $fiscalYear) => $fiscalYear->hasOpeningBalances())
            ?->year;

        if ($repriseYear !== null) {
            $closedYears = FiscalYear::withoutGlobalScopes()
                ->where('user_id', $user->id)
                ->where('year', '>=', $repriseYear)
                ->where('status', FiscalYear::STATUS_CLOSED)
                ->pluck('year')
                ->map(fn ($year) => (int) $year)
                ->all();

            $year = (int) $repriseYear;
            while (in_array($year, $closedYears, true)) {
                $year++;
            }

            return $year;
        }

        $chainStart = FiscalYear::withoutGlobalScopes()
            ->where('user_id', $user->id)
            ->min('year') ?? $this->firstActivityYear($user);

        for ($y = (int) $chainStart; $y < $currentYear; $y++) {
            $exists = FiscalYear::withoutGlobalScopes()
                ->where('user_id', $user->id)
                ->where('year', $y)
                ->exists();

            if (! $exists) {
                return $y;
            }
        }

        $latestDraft = FiscalYear::withoutGlobalScopes()
            ->where('user_id', $user->id)
            ->where('status', FiscalYear::STATUS_DRAFT)
            ->max('year');

        return $latestDraft !== null
            ? (int) $latestDraft
            : max($currentYear - 1, min((int) $chainStart, $currentYear));
    }

    /**
     * Comparaison micro-BIC vs régime réel pour une année.
     *
     * `$abatement` reste le taux brut ("50"/"30"…) pour compatibilité avec les
     * appelants existants (simulateur, outils MCP) : le plafond associé est
     * retrouvé via `App\Support\MicroBicRules::ceilingForRate()`, seule source des
     * barèmes. Au-delà du plafond, `available` passe à `false` et `unavailable_reason`
     * porte le motif — le micro-BIC ne doit alors plus être présenté comme possible.
     *
     * @return array{
     *     gross_income: string,
     *     micro_bic_result: string,
     *     real_result: string,
     *     advantage: string,
     *     recommended: string,
     *     available: bool,
     *     unavailable_reason: ?string
     * }
     */
    public function compareMicroBicVsReal(User $user, int $year, string $abatement = '50'): array
    {
        $properties = Property::withoutGlobalScopes()->where('user_id', $user->id)->get();

        // CA brut (montants loyers sans déduire les commissions). L'avantage en nature
        // (occupation personnelle) n'est pas un loyer acquis d'un client — le micro-BIC n'a
        // pas de charges à en déduire, cette recette n'a donc pas lieu d'y figurer (OP 3221,
        // BOI-BIC-CHAMP-40-10 § 110).
        $grossIncome = '0';
        foreach ($properties as $property) {
            $income = $property->incomes()
                ->whereYear('income_date', $year)
                ->where('nature', '!=', Income::NATURE_PRIVATE_USE)
                ->sum('amount');
            $grossIncome = bcadd($grossIncome, (string) $income, 0);
        }

        // Micro-BIC : CA × (1 - abattement/100)
        $microBicResult = bcmul(
            $grossIncome,
            bcsub('1', bcdiv($abatement, '100', 10), 10),
            0
        );

        // Régime réel : résultat fiscal calculé, sans rien enregistrer (une comparaison
        // ne doit ni créer ni recalculer d'exercice)
        $fiscalYear = $this->preview($user, $year);
        $realResult = (string) $fiscalYear->fiscal_result;

        // Avantage du réel (positif = le réel est mieux)
        $advantage = bcsub($microBicResult, $realResult, 0);

        $grossIncomeInt = (int) $grossIncome;

        return [
            'gross_income'     => $grossIncome,
            'micro_bic_result' => $microBicResult,
            'real_result'      => $realResult,
            'advantage'        => $advantage,
            'recommended'      => bccomp($realResult, $microBicResult, 0) < 0 ? 'real' : 'micro_bic',
            // Micro-BIC : mêmes règles qu'un dossier individuel pour une indivision (piège P13,
            // simplification du 2026-10-15 — voir App\Support\Indivision). Le plafond porte déjà
            // sur les recettes TOTALES, puisque le dossier de l'indivision les contient toutes.
            'available'        => MicroBicRules::isAvailableForRate($abatement, $year, $grossIncomeInt),
            'unavailable_reason' => MicroBicRules::unavailableReasonForRate($abatement, $year, $grossIncomeInt),
            'warning'          => null,
        ];
    }
}
