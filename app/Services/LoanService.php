<?php

namespace App\Services;

use App\Models\Loan;
use App\Models\LoanPayment;
use App\Models\Property;

class LoanService
{
    /**
     * (Re)calcule le tableau d'amortissement théorique.
     *
     * ⚠️ Un emprunt dont les échéances ont été IMPORTÉES depuis le tableau de la
     * banque (`schedule_source = imported`) porte le réel : différé, assurance
     * dégressive, modulation. Le recalculer effacerait des intérêts déductibles
     * déjà déclarés — on ne le fait donc que sur demande explicite ($force),
     * via l'action « Recalculer le tableau théorique » de la fiche emprunt.
     *
     * @return bool Faux si le tableau importé a été préservé.
     */
    public function generateSchedule(Loan $loan, bool $force = false): bool
    {
        if ($loan->hasImportedSchedule() && ! $force) {
            return false;
        }

        $loan->payments()->delete();

        // Respecter la mensualité si l'utilisateur en a saisi une > 0
        if (! ($loan->monthly_payment > 0)) {
            $loan->update(['monthly_payment' => $this->theoreticalMonthlyPayment($loan)]);
        }

        foreach ($this->computeScheduleRows($loan) as $row) {
            LoanPayment::create(['loan_id' => $loan->id] + $row);
        }

        // Un recalcul forcé remet l'emprunt sur le tableau théorique : sans
        // cela, la garde ci-dessus continuerait de protéger des lignes qui ne
        // viennent plus de la banque.
        if ($loan->hasImportedSchedule()) {
            $loan->forceFill(['schedule_source' => Loan::SCHEDULE_COMPUTED])->save();
        }

        return true;
    }

    /**
     * Mensualité hors assurance d'un prêt amortissable à échéances constantes.
     */
    public function theoreticalMonthlyPayment(Loan $loan): int
    {
        $capitalCents = (int) $loan->amount;
        $monthlyRate = ((float) $loan->annual_rate / 100) / 12;
        $months = max(1, (int) $loan->duration_months);

        if ($monthlyRate == 0) {
            return (int) round($capitalCents / $months);
        }

        return (int) round(($capitalCents * $monthlyRate) / (1 - pow(1 + $monthlyRate, -$months)));
    }

    /**
     * Lignes du tableau d'amortissement théorique, calculées sans rien écrire en base :
     * `generateSchedule()` les enregistre, la fiche emprunt s'en sert pour comparer un
     * tableau importé au théorique. Un seul calcul pour les deux.
     *
     * 1re période brisée (issues #31 et #32) : quand la 1re échéance ne tombe pas un mois
     * après le déblocage, ses intérêts sont ceux d'un mois (taux annuel / 12) au prorata
     * des jours réels de la période, rapportés aux jours de la période mensuelle qui se
     * termine à la 1re échéance (du 20/03 au 20/04 : 31 jours). C'est le calcul des banques,
     * vérifié au centime sur un tableau réel (#32) : 250 € + 250 € × 10 / 31 = 330,65 €
     * pour 41 jours, là où le taux annuel sur 365 jours (v2.6.0) donnait 336,99 €.
     * La part de capital reste celle d'une échéance normale : la 1re échéance est plus (ou
     * moins) élevée, et le capital restant suit le même chemin jusqu'à zéro.
     *
     * @return list<array{payment_date: string, month_number: int, capital_amount: int, interest_amount: int, insurance_amount: int, remaining_capital: int}> centimes
     */
    public function computeScheduleRows(Loan $loan): array
    {
        $annualRate = (float) $loan->annual_rate / 100;
        $monthlyRate = $annualRate / 12;
        $months = (int) $loan->duration_months;
        $remaining = (int) $loan->amount;
        $monthlyPaymentCents = $loan->monthly_payment > 0
            ? (int) $loan->monthly_payment
            : $this->theoreticalMonthlyPayment($loan);

        $firstPeriodDays = null;
        $referenceDays = null;
        if ($loan->hasBrokenFirstPeriod()) {
            $firstPayment = $loan->first_payment_date->copy()->startOfDay();
            $firstPeriodDays = (int) $loan->start_date->copy()->startOfDay()->diffInDays($firstPayment);
            $referenceDays = (int) $firstPayment->copy()->subMonthNoOverflow()->diffInDays($firstPayment);
        }

        $timeline = $this->insuranceTimeline($loan);
        $rows = [];

        for ($i = 1; $i <= $months; $i++) {
            $paymentDate = $loan->paymentDate($i);
            $applicable = $this->insuranceAt($timeline, $paymentDate);

            // Pourcentage annuel, comme annual_rate ci-dessus : la division par 100
            // manquait ici, ce qui rendait l'assurance variable 100 fois trop chère.
            $insuranceRate = (float) $applicable['insurance_rate'] / 100;

            // Assurance : fixe ou variable
            if ($applicable['insurance_type'] === Loan::INSURANCE_VARIABLE && $insuranceRate > 0) {
                $monthlyInsurance = (int) round($remaining * ($insuranceRate / 12));
            } else {
                $monthlyInsurance = $applicable['insurance_monthly'];
            }

            $monthInterest = (int) round($remaining * $monthlyRate);
            $interest = $i === 1 && $firstPeriodDays !== null
                ? (int) round($remaining * $monthlyRate * $firstPeriodDays / $referenceDays)
                : $monthInterest;

            if ($i === $months) {
                $capitalPaid = $remaining;
                $remaining = 0;
            } else {
                $capitalPaid = $monthlyPaymentCents - $monthInterest;
                $remaining -= $capitalPaid;
            }

            $rows[] = [
                'payment_date'     => $paymentDate->format('Y-m-d'),
                'month_number'     => $i,
                'capital_amount'   => $capitalPaid,
                'interest_amount'  => $interest,
                'insurance_amount' => $monthlyInsurance,
                'remaining_capital' => max(0, $remaining),
            ];
        }

        return $rows;
    }

    /**
     * Ligne du temps de l'assurance emprunteur (OP 3010, délégation en cours de prêt) :
     * les colonnes propres de l'emprunt (assurance INITIALE, à `start_date`) suivies de
     * chaque `LoanInsurancePeriod` (un CHANGEMENT, à sa `effective_date`), triées. Toujours
     * au moins une entrée — le premier élément couvre toute la durée tant qu'aucune
     * délégation n'a été saisie.
     *
     * @return list<array{effective_date: \Carbon\Carbon, insurance_type: string, insurance_monthly: int, insurance_rate: string}>
     */
    private function insuranceTimeline(Loan $loan): array
    {
        $timeline = [[
            'effective_date' => $loan->start_date,
            'insurance_type' => $loan->insurance_type ?? Loan::INSURANCE_FIXED,
            'insurance_monthly' => (int) ($loan->insurance_monthly ?? 0),
            'insurance_rate' => (string) ($loan->insurance_rate ?? '0'),
        ]];

        foreach ($loan->insurancePeriods as $period) {
            $timeline[] = [
                'effective_date' => $period->effective_date,
                'insurance_type' => $period->insurance_type,
                'insurance_monthly' => (int) $period->insurance_monthly,
                'insurance_rate' => (string) $period->insurance_rate,
            ];
        }

        return $timeline;
    }

    /**
     * Entrée de la ligne du temps applicable à une date d'échéance donnée : la DERNIÈRE
     * dont la date d'effet n'est pas postérieure (la ligne du temps est triée, et son
     * premier élément — l'assurance initiale — couvre toujours `start_date`).
     *
     * @param  list<array{effective_date: \Carbon\Carbon, insurance_type: string, insurance_monthly: int, insurance_rate: string}>  $timeline
     */
    private function insuranceAt(array $timeline, \Carbon\Carbon $paymentDate): array
    {
        $applicable = $timeline[0];

        foreach ($timeline as $entry) {
            if ($entry['effective_date']->greaterThan($paymentDate)) {
                break;
            }

            $applicable = $entry;
        }

        return $applicable;
    }

    public function getDeductibleInterest(Loan $loan, int $year): int
    {
        $charges = $this->financialChargesForYear($loan, $year);
        $total = bcadd($charges['interest'], $charges['insurance'], 0);
        $quotaShare = $loan->property->quota_share;

        return (int) $loan->prorate((string) $total, $quotaShare);
    }

    /**
     * Fraction des frais d'emprunt déductible au titre d'une année (art. 39-1-1° quater
     * CGI, BOI-BIC-CHG-20-30-40).
     *
     * - **Déduction immédiate** (option d'étalement absente, ou frais payés avant l'année
     *   où elle prend effet) : tout est déduit l'année du paiement, rien avant ni après. La
     *   méthode d'étalement et le remboursement anticipé sont alors sans objet : tout a déjà
     *   été déduit avant qu'ils ne puissent jouer un rôle.
     * - **Étalement** (§ 60 : méthode choisie PAR EMPRUNT, `Loan::fees_spread_method`) :
     *   - `linear` (défaut, § 70, sans prorata temporis) : fraction annuelle =
     *     frais × 12 / `duration_months`, la PREMIÈRE année pleine comme les suivantes — ce
     *     n'est pas un amortissement au sens du 39-1-2° (§ 60).
     *   - `interest` (§ 100-110) : fraction de l'année k = frais × intérêts courus de k /
     *     intérêts totaux du prêt — nécessite un tableau d'amortissement ; à défaut, repli
     *     silencieux sur `linear` (signalé par `GetLoan` via `effectiveFeesSpreadMethod()`).
     *   Dans les deux cas, les années se comptent à partir de celle du paiement et la
     *   DERNIÈRE fraction prend le reliquat, pour que la somme retombe exactement sur
     *   `fees_amount` malgré la troncature bcmath de chaque fraction.
     * - **Remboursement anticipé** (§ 120-130, seulement en étalement) : le solde non
     *   encore déduit AU DÉBUT de l'année du remboursement devient déductible au prorata du
     *   capital remboursé par anticipation (solde × capital remboursé / capital restant dû
     *   avant le remboursement) ; le reste est ré-étalé sur la durée restante, SELON LA MÊME
     *   MÉTHODE, et L'ANNÉE DU REMBOURSEMENT EST LA PREMIÈRE DE CE RÉ-ÉTALEMENT (exemple
     *   chiffré du § 130, vérifié : prêt de 12 ans, frais étalés dès l'année 1, remboursement
     *   du tiers du capital en année 5 — le ré-étalement porte sur les années 5 à 12 (8
     *   années), pas 6 à 12 ; l'année 5 cumule donc la part accélérée et sa propre fraction de
     *   ré-étalement). Un remboursement total (capital remboursé ≥ capital restant dû) rend
     *   donc tout le solde déductible l'année même du remboursement, sans rien à ré-étaler.
     *
     * Avant quote-part : l'appelant applique `Loan::prorate()`, comme pour les intérêts
     * et l'assurance emprunteur — jamais appliquée deux fois par ses propres appelants.
     *
     * @return array{deducted: string, remaining_end: string, mode: string} centimes (bcmath, non proratés)
     */
    /**
     * Intérêts et assurance emprunteur déductibles au titre d'une année, avant quote-part
     * (l'appelant applique `Loan::prorate()`). Somme de `deductiblePaymentsForYear()`.
     *
     * @return array{interest: string, insurance: string} centimes (bcmath, non proratés)
     */
    public function financialChargesForYear(Loan $loan, int $year): array
    {
        $charges = ['interest' => '0', 'insurance' => '0'];

        foreach ($this->deductiblePaymentsForYear($loan, $year) as $row) {
            $charges['interest'] = bcadd($charges['interest'], $row['interest'], 0);
            $charges['insurance'] = bcadd($charges['insurance'], $row['insurance'], 0);
        }

        return $charges;
    }

    /**
     * Échéances payées dans l'année, avec la part d'intérêts et d'assurance qui est une
     * charge de l'activité. Une seule définition pour le résultat fiscal, le FEC,
     * l'assistant d'exercice et le simulateur, qui sommaient chacun `whereYear()`.
     *
     * Sans borne (`Property::financialChargesStartDate()` nulle, le cas de presque tous
     * les dossiers), chaque échéance de l'année compte en entier, comme toujours.
     * Pour un bien occupé à titre privé avant la location (issue #27) :
     * - les années antérieures à la mise en location ne portent aucune charge ;
     * - l'année de la mise en location, une échéance payée le jour de la borne ou avant
     *   est exclue, une échéance dont toute la période suit la borne compte en entier, et
     *   l'échéance à cheval est proratisée en jours sur la période qu'elle rémunère (de
     *   l'échéance précédente à la sienne ; pour la toute première, du déblocage des
     *   fonds si la date de la 1re échéance est saisie, sinon un mois avant) ;
     * - les années suivantes ne changent pas.
     *
     * @return list<array{payment: LoanPayment, interest: string, insurance: string}> centimes (bcmath, non proratés)
     */
    public function deductiblePaymentsForYear(Loan $loan, int $year): array
    {
        $start = $loan->property?->financialChargesStartDate();
        $full = fn (LoanPayment $payment): array => [
            'payment' => $payment,
            'interest' => (string) (int) $payment->interest_amount,
            'insurance' => (string) (int) $payment->insurance_amount,
        ];

        if ($start === null || $year > (int) $start->year) {
            return $loan->payments()->whereYear('payment_date', $year)->get()->map($full)->all();
        }

        if ($year < (int) $start->year) {
            return [];
        }

        $start = $start->copy()->startOfDay();
        $previous = null;
        $rows = [];

        $payments = $loan->payments()->reorder()
            ->whereYear('payment_date', '<=', $year)
            ->orderBy('payment_date')->orderBy('month_number')
            ->get();

        foreach ($payments as $payment) {
            $paidOn = $payment->payment_date->copy()->startOfDay();
            $periodStart = $previous ?? ($loan->first_payment_date !== null
                ? $loan->start_date->copy()->startOfDay()
                : $paidOn->copy()->subMonthNoOverflow());
            $previous = $paidOn;

            if ((int) $paidOn->year !== $year || $paidOn->lessThanOrEqualTo($start)) {
                continue;
            }

            if ($periodStart->greaterThanOrEqualTo($start)) {
                $rows[] = $full($payment);

                continue;
            }

            $rentedDays = (string) (int) $start->diffInDays($paidOn);
            $periodDays = (string) max(1, (int) $periodStart->diffInDays($paidOn));

            $rows[] = [
                'payment' => $payment,
                'interest' => bcdiv(bcmul((string) $payment->interest_amount, $rentedDays, 0), $periodDays, 0),
                'insurance' => bcdiv(bcmul((string) $payment->insurance_amount, $rentedDays, 0), $periodDays, 0),
            ];
        }

        return $rows;
    }

    /**
     * `feesForYearUnbounded()` borné à la mise en location d'un bien occupé à titre
     * privé avant (issue #27, voir `financialChargesForYear()`) :
     * - avant l'année de la mise en location, rien n'est déductible ;
     * - l'année de la mise en location, des frais en déduction immédiate ne le sont que
     *   s'ils ont été payés à partir de la borne, et une fraction étalée est proratisée
     *   en jours (de la borne au 31 décembre, sur les jours de l'année).
     *
     * `remaining_end` ne change pas : la part de la période privée n'est ni déduite ni
     * reportée, elle est perdue — le reste à étaler au bilan n'en dépend pas.
     *
     * @return array{deducted: string, remaining_end: string, mode: string} centimes (bcmath, non proratés)
     */
    public function feesForYear(Loan $loan, int $year): array
    {
        $result = $this->feesForYearUnbounded($loan, $year);
        $start = $loan->property?->financialChargesStartDate();

        if ($start === null || $year > (int) $start->year || bccomp($result['deducted'], '0', 0) === 0) {
            return $result;
        }

        if ($year < (int) $start->year) {
            return ['deducted' => '0'] + $result;
        }

        $start = $start->copy()->startOfDay();

        if ($result['mode'] === 'immediate') {
            return $loan->feesEffectiveDate()->copy()->startOfDay()->lessThan($start)
                ? ['deducted' => '0'] + $result
                : $result;
        }

        $rentedDays = (string) ((int) $start->diffInDays($start->copy()->endOfYear()->startOfDay()) + 1);
        $result['deducted'] = bcdiv(bcmul($result['deducted'], $rentedDays, 0), (string) $start->daysInYear, 0);

        return $result;
    }

    private function feesForYearUnbounded(Loan $loan, int $year): array
    {
        $fees = (string) $loan->fees_amount;

        if (bccomp($fees, '0', 0) <= 0) {
            return ['deducted' => '0', 'remaining_end' => '0', 'mode' => 'immediate'];
        }

        $paidOn = $loan->feesEffectiveDate();
        $paymentYear = (int) $paidOn->year;

        $spreadFrom = $loan->property?->user?->loan_fees_spread_from;
        $isSpread = $spreadFrom !== null && $paymentYear >= (int) $spreadFrom;

        if (! $isSpread) {
            return [
                'deducted' => $year === $paymentYear ? $fees : '0',
                'remaining_end' => '0',
                'mode' => 'immediate',
            ];
        }

        $months = max(1, (int) $loan->duration_months);
        $totalYears = (int) ceil($months / 12);
        $finalYear = $paymentYear + $totalYears - 1;
        $yearIndex = $year - $paymentYear; // 0 = année de paiement

        if ($yearIndex < 0 || $yearIndex >= $totalYears) {
            return ['deducted' => '0', 'remaining_end' => '0', 'mode' => 'spread'];
        }

        $schedule = $this->interestScheduleByYear($loan);
        $method = $loan->fees_spread_method === Loan::FEES_METHOD_INTEREST && $schedule !== null
            ? Loan::FEES_METHOD_INTEREST
            : Loan::FEES_METHOD_LINEAR;

        // Répartition « au repos », sans remboursement anticipé : c'est elle qu'applique un
        // emprunt qui va à son terme, et le point de départ du calcul avec remboursement.
        $rawFractions = $this->spreadFractions($fees, $paymentYear, $totalYears, $months, $method, $schedule);

        $earlyDate = $loan->early_repayment_date;
        $earlyAmount = (int) ($loan->early_repayment_amount ?? 0);

        if ($earlyDate === null || $earlyAmount <= 0) {
            return $this->fractionResult($rawFractions, $paymentYear, $year, $fees);
        }

        $repayYear = (int) $earlyDate->year;

        // Remboursement anticipé hors de la période d'étalement (avant le premier
        // paiement des frais, ou déjà après son terme naturel) : sans effet.
        if ($repayYear < $paymentYear || $repayYear > $finalYear || $year < $repayYear) {
            return $this->fractionResult($rawFractions, $paymentYear, $year, $fees);
        }

        // --- § 120-130, à partir de l'année du remboursement anticipé ---
        $cumulativeBeforeRepayYear = '0';
        for ($y = $paymentYear; $y < $repayYear; $y++) {
            $cumulativeBeforeRepayYear = bcadd($cumulativeBeforeRepayYear, $rawFractions[$y], 0);
        }
        $balanceBeforeRepay = bcsub($fees, $cumulativeBeforeRepayYear, 0);

        if (bccomp($balanceBeforeRepay, '0', 0) <= 0) {
            // Plus rien à déduire avant même le remboursement (cas limite) : il n'a aucun effet.
            return $this->fractionResult($rawFractions, $paymentYear, $year, $fees);
        }

        $capitalOutstanding = (string) $loan->capitalOutstandingBefore($earlyDate);

        if (bccomp($capitalOutstanding, '0', 0) <= 0) {
            // Capital déjà nul avant même le remboursement (cas limite) : rien à proratiser,
            // le solde restant devient intégralement déductible.
            $accelerated = $balanceBeforeRepay;
        } else {
            // On ne peut pas rembourser plus que le capital restant dû : un montant saisi
            // trop grand est ramené à celui-ci (remboursement total).
            $capitalRepaid = (string) min($earlyAmount, (int) $capitalOutstanding);
            $accelerated = bcdiv(bcmul($balanceBeforeRepay, $capitalRepaid, 0), $capitalOutstanding, 0);
        }

        if (bccomp($accelerated, $balanceBeforeRepay, 0) > 0) {
            $accelerated = $balanceBeforeRepay;
        }

        $remainingAfterAccelerated = bcsub($balanceBeforeRepay, $accelerated, 0);

        // Ré-étalement du reste sur les années restantes du prêt, L'ANNÉE DU REMBOURSEMENT
        // COMPRISE (exemple chiffré du § 130 : prêt de 12 ans, frais étalés dès l'année 1,
        // remboursement du tiers du capital en année 5 — le ré-étalement porte sur les
        // années 5 à 12, soit 8 années, PAS 7, et l'année 5 cumule donc la part accélérée
        // ET sa propre fraction de ré-étalement). `spreadFractions()` retombe déjà sur
        // linear à défaut de tableau d'amortissement.
        $remainingDurationYears = $finalYear - $repayYear + 1;
        $postFractions = $this->spreadFractions(
            $remainingAfterAccelerated,
            $repayYear,
            $remainingDurationYears,
            $remainingDurationYears * 12,
            $method,
            $schedule,
        );

        if ($year === $repayYear) {
            $deducted = bcadd($accelerated, $postFractions[$repayYear], 0);
            $remainingEnd = bcsub($remainingAfterAccelerated, $postFractions[$repayYear], 0);

            return ['deducted' => $deducted, 'remaining_end' => $remainingEnd, 'mode' => 'spread'];
        }

        $deducted = $postFractions[$year] ?? '0';
        $cumulativePost = '0';
        for ($y = $repayYear; $y <= $year; $y++) {
            $cumulativePost = bcadd($cumulativePost, $postFractions[$y] ?? '0', 0);
        }
        $remainingEnd = bcsub($remainingAfterAccelerated, $cumulativePost, 0);

        return ['deducted' => $deducted, 'remaining_end' => $remainingEnd, 'mode' => 'spread'];
    }

    /**
     * Méthode d'étalement RÉELLEMENT appliquée à un emprunt, après repli éventuel.
     *
     * `interest` (§ 100-110) suppose un tableau d'amortissement : sans lui, impossible de
     * connaître les intérêts courus année par année, et `feesForYear()` retombe en silence
     * sur `linear`. Ce repli doit être visible quelque part — `GetLoan` s'en sert pour le dire.
     *
     * @return array{requested: string, applied: string, fallback: bool}
     */
    public function effectiveFeesSpreadMethod(Loan $loan): array
    {
        $requested = $loan->fees_spread_method ?? Loan::FEES_METHOD_LINEAR;

        if ($requested !== Loan::FEES_METHOD_INTEREST) {
            return ['requested' => $requested, 'applied' => Loan::FEES_METHOD_LINEAR, 'fallback' => false];
        }

        $hasSchedule = $this->interestScheduleByYear($loan) !== null;

        return [
            'requested' => $requested,
            'applied' => $hasSchedule ? Loan::FEES_METHOD_INTEREST : Loan::FEES_METHOD_LINEAR,
            'fallback' => ! $hasSchedule,
        ];
    }

    /**
     * Résultat de `feesForYear()` pour une répartition déjà calculée (sans remboursement
     * anticipé, ou hors de son champ), à partir du tableau année => fraction de
     * `spreadFractions()`.
     */
    private function fractionResult(array $fractions, int $paymentYear, int $year, string $fees): array
    {
        $deducted = $fractions[$year] ?? '0';
        $cumulative = '0';
        foreach ($fractions as $y => $amount) {
            if ($y <= $year) {
                $cumulative = bcadd($cumulative, $amount, 0);
            }
        }

        return [
            'deducted' => $deducted,
            'remaining_end' => bcsub($fees, $cumulative, 0),
            'mode' => 'spread',
        ];
    }

    /**
     * Répartit `$amount` sur `$numYears` années calendaires à partir de `$startYear`, la
     * DERNIÈRE absorbant le reliquat de troncature pour que la somme retombe exactement sur
     * `$amount`.
     *
     * - `interest` : pondère chaque année par ses intérêts courus (`$scheduleByYear`,
     *   restreint à la période demandée) — sans ça, décroissant avec le capital restant dû,
     *   comme l'exige le § 100-110. Si le total des poids sur la période est nul (prêt à
     *   taux 0, ou aucune échéance sur cette période précise), repli sur `linear` pour CET
     *   appel seulement.
     * - `linear` : taux mensuel `$amount / $monthsForRate × 12`, appliqué aux `$numYears - 1`
     *   premières années — c'est ce qui reproduit, pour la répartition initiale, la formule
     *   du lot 1 (`$monthsForRate` = durée du prêt en mois, qui peut différer de
     *   `$numYears × 12` quand la durée n'est pas un multiple de 12). Pour un ré-étalement
     *   après remboursement anticipé, l'appelant passe `$numYears × 12` : il n'y a alors plus
     *   de notion de mois, seulement d'années pleines restantes.
     *
     * @param  array<int, string>|null  $scheduleByYear
     * @return array<int, string> année => centimes (bcmath), sommant exactement à `$amount`
     */
    private function spreadFractions(
        string $amount,
        int $startYear,
        int $numYears,
        int $monthsForRate,
        string $method,
        ?array $scheduleByYear,
    ): array {
        $years = range($startYear, $startYear + $numYears - 1);

        if ($method === Loan::FEES_METHOD_INTEREST && $scheduleByYear !== null) {
            $totalWeight = '0';
            $weights = [];
            foreach ($years as $y) {
                $weights[$y] = $scheduleByYear[$y] ?? '0';
                $totalWeight = bcadd($totalWeight, $weights[$y], 0);
            }

            if (bccomp($totalWeight, '0', 0) > 0) {
                $fractions = [];
                $cumulative = '0';
                foreach ($years as $index => $y) {
                    if ($index === $numYears - 1) {
                        $fractions[$y] = bcsub($amount, $cumulative, 0);
                        break;
                    }

                    $fractions[$y] = bcdiv(bcmul($amount, $weights[$y], 0), $totalWeight, 0);
                    $cumulative = bcadd($cumulative, $fractions[$y], 0);
                }

                return $fractions;
            }
            // Aucun intérêt sur cette période : impossible de pondérer, on retombe sur le
            // linéaire ci-dessous pour cette répartition précise.
        }

        $annual = bcdiv(bcmul($amount, '12', 0), (string) $monthsForRate, 0);
        $fractions = [];
        $cumulative = '0';
        foreach ($years as $index => $y) {
            if ($index === $numYears - 1) {
                $fractions[$y] = bcsub($amount, $cumulative, 0);
                break;
            }

            $fractions[$y] = $annual;
            $cumulative = bcadd($cumulative, $annual, 0);
            if (bccomp($cumulative, $amount, 0) >= 0) {
                $cumulative = $amount;
            }
        }

        return $fractions;
    }

    /**
     * Intérêts courus par année calendaire de paiement, sur TOUTE la durée du prêt — la
     * base du prorata § 100-110. `null` si l'emprunt ne porte encore aucune échéance (ni
     * calculée, ni importée) : signal pour `feesForYear()`/`effectiveFeesSpreadMethod()`
     * de retomber sur le linéaire, faute de pouvoir mesurer des intérêts courus.
     *
     * @return array<int, string>|null année => centimes (bcmath)
     */
    private function interestScheduleByYear(Loan $loan): ?array
    {
        $payments = $loan->payments()->get(['payment_date', 'interest_amount']);

        if ($payments->isEmpty()) {
            return null;
        }

        $byYear = [];
        foreach ($payments as $payment) {
            $y = (int) $payment->payment_date->year;
            $byYear[$y] = bcadd($byYear[$y] ?? '0', (string) $payment->interest_amount, 0);
        }

        return $byYear;
    }

    /**
     * Charges d'emprunt d'un bien pour une projection pluriannuelle : intérêts, assurance et
     * frais déduits, après quote-part (`Loan::prorate()`).
     *
     * Partagée par `Projection` (page) et `GetProjection` (MCP), qui en dupliquaient chacun
     * leur version avant le 2026-11-16 — et qui, en réalité, ne calculaient ni l'une ni
     * l'autre : ni les intérêts, ni l'assurance d'un emprunt n'entraient dans leurs charges
     * projetées, contrairement à `FiscalYearService::computeTotals()`. Les échéances d'un
     * emprunt sont déterministes sur toute sa durée (`LoanService::generateSchedule()` les
     * a déjà posées), donc interrogeables directement pour une année future — à la
     * différence des recettes et charges courantes, qui n'ont pas d'échéancier et que ces
     * deux appelants estiment par ailleurs sur la moyenne des années passées.
     *
     * @return int centimes, après quote-part
     */
    public function projectedLoanChargesForYear(Property $property, int $year): int
    {
        $total = 0;

        foreach ($property->loans as $loan) {
            $charges = $this->financialChargesForYear($loan, $year);
            $interest = (int) $charges['interest'];
            $insurance = (int) $charges['insurance'];
            $fees = (int) $this->feesForYear($loan, $year)['deducted'];

            $total += (int) $loan->prorate((string) ($interest + $insurance + $fees), $property->quota_share);
        }

        return $total;
    }
}
