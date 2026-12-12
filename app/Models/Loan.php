<?php

namespace App\Models;

use App\Models\Concerns\HasDocuments;
use App\Models\Scopes\BelongsToUserThroughPropertyScope;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Emprunt immobilier associé à un bien LMNP.
 *
 * Les intérêts d'emprunt sont déductibles en charges (compte 661).
 * L'assurance emprunteur est déductible séparément (compte 616).
 *
 * @property int         $id
 * @property int         $property_id
 * @property string|null $bank_name
 * @property int         $amount             centimes - capital emprunté
 * @property float       $annual_rate        taux annuel (ex : 1.500 pour 1,5 %)
 * @property int         $duration_months
 * @property \Carbon\Carbon $start_date         date de déblocage des fonds
 * @property \Carbon\Carbon|null $first_payment_date date de la 1re échéance, si elle ne tombe pas un mois après le déblocage (issue #31)
 * @property int         $monthly_payment    centimes
 * @property int         $insurance_monthly  centimes
 * @property bool        $is_dedicated       finance exclusivement le logement loué (pas de quote-part)
 * @property int         $fees_amount        centimes - frais d'emprunt (dossier, courtage, caution non restituable)
 * @property \Carbon\Carbon|null $fees_paid_on date effective de paiement des frais (défaut : start_date)
 * @property string      $fees_spread_method méthode d'étalement PAR EMPRUNT : linear (défaut) ou interest
 * @property \Carbon\Carbon|null $early_repayment_date   date d'un remboursement anticipé, le cas échéant
 * @property int|null    $early_repayment_amount centimes - capital remboursé par anticipation à cette date
 */
#[ScopedBy([BelongsToUserThroughPropertyScope::class])]
class Loan extends Model
{
    use HasDocuments;

    public const INSURANCE_FIXED = 'fixed';
    public const INSURANCE_VARIABLE = 'variable';

    /** Tableau d'amortissement recalculable à volonté par LoanService. */
    public const SCHEDULE_COMPUTED = 'computed';

    /** Échéances réelles de la banque : à ne jamais écraser sans confirmation. */
    public const SCHEDULE_IMPORTED = 'imported';

    /**
     * Champs qui alimentent directement LoanService::generateSchedule() : les modifier
     * invalide le tableau théorique, que l'édition (panel comme MCP) régénère alors.
     */
    public const AMORTIZATION_FIELDS = [
        'amount', 'annual_rate', 'duration_months', 'start_date', 'first_payment_date',
        'monthly_payment', 'insurance_type', 'insurance_monthly', 'insurance_rate',
    ];

    /** Étalement en fractions annuelles égales, sans prorata temporis (BOI-BIC-CHG-20-30-40 § 70). */
    public const FEES_METHOD_LINEAR = 'linear';

    /** Étalement proratisé sur les intérêts courus de chaque année (§ 100-110). */
    public const FEES_METHOD_INTEREST = 'interest';

    protected $fillable = [
        'property_id',
        'bank_name',
        'amount',
        'annual_rate',
        'duration_months',
        'start_date',
        'first_payment_date',
        'monthly_payment',
        'insurance_monthly',
        'insurance_type',
        'insurance_rate',
        'schedule_source',
        'is_dedicated',
        'fees_amount',
        'fees_paid_on',
        'fees_spread_method',
        'early_repayment_date',
        'early_repayment_amount',
    ];

    public static function insuranceTypeLabels(): array
    {
        return [
            self::INSURANCE_FIXED => 'Montant fixe mensuel',
            self::INSURANCE_VARIABLE => 'Taux sur capital restant dû',
        ];
    }

    public static function feesSpreadMethodLabels(): array
    {
        return [
            self::FEES_METHOD_LINEAR => 'Fractions annuelles égales',
            self::FEES_METHOD_INTEREST => 'Au prorata des intérêts courus',
        ];
    }

    protected function casts(): array
    {
        return [
            'start_date'    => 'date',
            'first_payment_date' => 'date',
            'annual_rate'   => 'decimal:3',
            'is_dedicated'  => 'boolean',
            'fees_paid_on'  => 'date',
            'early_repayment_date' => 'date',
        ];
    }

    /**
     * Date effective de paiement des frais d'emprunt : `fees_paid_on` si saisie,
     * sinon la date de mise en place de l'emprunt (BOI-BIC-CHG-20-30-40 § 30-50 : l'option
     * s'exerce par la première inscription en charges à répartir, il faut donc une date
     * certaine même quand l'utilisateur ne l'a pas renseignée).
     */
    public function feesEffectiveDate(): \Carbon\Carbon
    {
        return $this->fees_paid_on ?? $this->start_date;
    }

    /**
     * Date de l'échéance n° `$number` (1 = la première). Sans `first_payment_date`, la
     * règle historique : `$number` mois après le déblocage. Avec, la 1re échéance tombe
     * à cette date et les suivantes de mois en mois (issue #31). Les deux branches ne
     * sont pas fusionnées : `addMonths()` déborde en fin de mois (31 janvier + 1 mois =
     * 3 mars), et composer deux ajouts changerait les dates des emprunts existants.
     */
    public function paymentDate(int $number): \Carbon\Carbon
    {
        return $this->first_payment_date !== null
            ? $this->first_payment_date->copy()->addMonths($number - 1)
            : $this->start_date->copy()->addMonths($number);
    }

    /**
     * Contrôle de cohérence de la date de 1re échéance, commun au formulaire et aux
     * outils MCP : postérieure au déblocage, et dans l'année qui suit. Au-delà, il
     * s'agit d'un différé d'amortissement, que le tableau théorique ne modélise pas
     * (le tableau de la banque, importé, le porte).
     *
     * @return string|null Message d'erreur, ou null si la date est acceptable.
     */
    public static function firstPaymentDateError(mixed $startDate, mixed $firstPaymentDate): ?string
    {
        if ($firstPaymentDate === null || $firstPaymentDate === '' || $startDate === null || $startDate === '') {
            return null;
        }

        $start = \Carbon\Carbon::parse($startDate)->startOfDay();
        $first = \Carbon\Carbon::parse($firstPaymentDate)->startOfDay();

        if ($first->lessThanOrEqualTo($start)) {
            return 'La 1re échéance doit tomber après le déblocage des fonds.';
        }

        if ($first->greaterThan($start->copy()->addYear())) {
            return 'La 1re échéance doit tomber dans l\'année qui suit le déblocage. Pour un différé plus long, importez le tableau de la banque.';
        }

        return null;
    }

    /**
     * 1re période brisée (issue #31) : la 1re échéance ne tombe pas un mois après le
     * déblocage, et la banque facture les intérêts des jours réels de cette période,
     * plus d'un mois (cas courant) ou moins.
     */
    public function hasBrokenFirstPeriod(): bool
    {
        return $this->first_payment_date !== null
            && ! $this->first_payment_date->isSameDay($this->start_date->copy()->addMonths(1));
    }

    public function getFeesAmountEurosAttribute(): string
    {
        return bcdiv((string) $this->fees_amount, '100', 2);
    }

    public function getEarlyRepaymentAmountEurosAttribute(): ?string
    {
        return $this->early_repayment_amount === null
            ? null
            : bcdiv((string) $this->early_repayment_amount, '100', 2);
    }

    /**
     * Applique la quote-part à un montant, sauf si l'emprunt est dédié (il finance
     * alors exclusivement le logement loué). Même logique que `is_dedicated` sur
     * Expense/Furniture/PropertyWork — centralisée ici pour n'être écrite qu'une
     * fois, et ne jamais être appliquée deux fois par ses appelants.
     */
    public function prorate(string $amountCents, string $quotaShare): string
    {
        return $this->is_dedicated ? $amountCents : bcmul($amountCents, $quotaShare, 0);
    }

    // -------------------------------------------------------------------------
    // Accesseurs euros
    // -------------------------------------------------------------------------

    public function getAmountEurosAttribute(): string
    {
        return bcdiv((string) $this->amount, '100', 2);
    }

    public function getMonthlyPaymentEurosAttribute(): string
    {
        return bcdiv((string) $this->monthly_payment, '100', 2);
    }

    public function getInsuranceMonthlyEurosAttribute(): string
    {
        return bcdiv((string) $this->insurance_monthly, '100', 2);
    }

    /**
     * Assurance applicable AUJOURD'HUI (délégation d'assurance en cours de prêt, OP 3010) :
     * la dernière période dont la date d'effet n'est pas dans le futur, sinon les propres
     * colonnes de l'emprunt (aucune délégation jamais saisie). Sert à l'affichage (colonne
     * de la liste des emprunts) — le calcul du tableau d'amortissement, lui, passe par
     * `LoanService::insuranceTimeline()`, qui doit résoudre l'assurance applicable à
     * CHAQUE échéance, pas seulement celle d'aujourd'hui.
     *
     * @return array{type: string, monthly: int, rate: string, effective_date: ?\Carbon\Carbon}
     */
    public function currentInsurance(): array
    {
        $period = $this->insurancePeriods()
            ->where('effective_date', '<=', now()->toDateString())
            ->orderByDesc('effective_date')
            ->first();

        if ($period === null) {
            return [
                'type' => $this->insurance_type ?? self::INSURANCE_FIXED,
                'monthly' => (int) $this->insurance_monthly,
                'rate' => (string) ($this->insurance_rate ?? '0'),
                'effective_date' => null,
            ];
        }

        return [
            'type' => $period->insurance_type,
            'monthly' => (int) $period->insurance_monthly,
            'rate' => (string) $period->insurance_rate,
            'effective_date' => $period->effective_date,
        ];
    }

    /**
     * Le tableau vient-il de la banque plutôt que de notre calcul ?
     *
     * Les échéances importées portent le réel (différé, assurance dégressive,
     * modulation) : les recalculer ferait varier les intérêts déductibles déjà
     * déclarés, d'où la garde dans LoanService::generateSchedule().
     */
    public function hasImportedSchedule(): bool
    {
        return $this->schedule_source === self::SCHEDULE_IMPORTED;
    }

    // -------------------------------------------------------------------------
    // Accesseurs calculés
    // -------------------------------------------------------------------------

    /**
     * Date de fin théorique de l'emprunt.
     */
    public function getEndDateAttribute(): \Carbon\Carbon
    {
        return $this->paymentDate((int) $this->duration_months);
    }

    /**
     * Durée en années (arrondie).
     */
    public function getDurationYearsAttribute(): int
    {
        return (int) ceil($this->duration_months / 12);
    }

    /**
     * Coût total de l'emprunt (intérêts + assurances).
     * Calculé à partir du tableau d'amortissement si disponible,
     * sinon estimé.
     */
    public function getTotalCostAttribute(): int
    {
        if ($this->payments()->exists()) {
            $totalInterests  = $this->payments()->sum('interest_amount');
            $totalInsurances = $this->payments()->sum('insurance_amount');

            return (int) bcadd((string) $totalInterests, (string) $totalInsurances, 0);
        }

        // Estimation simple
        $monthlyInsurance = (int) bcmul(
            (string) $this->insurance_monthly,
            (string) $this->duration_months,
            0
        );

        $estimatedTotal = (int) bcmul(
            (string) $this->monthly_payment,
            (string) $this->duration_months,
            0
        );

        return (int) bcsub(
            bcadd((string) $estimatedTotal, (string) $monthlyInsurance, 0),
            (string) $this->amount,
            0
        );
    }

    // -------------------------------------------------------------------------
    // Méthodes métier
    // -------------------------------------------------------------------------

    /**
     * Retourne le total des intérêts déductibles pour une année fiscale.
     */
    public function getInterestsForYear(int $year): int
    {
        return (int) $this->payments()
            ->whereYear('payment_date', $year)
            ->sum('interest_amount');
    }

    /**
     * Retourne le total des assurances déductibles pour une année fiscale.
     */
    public function getInsuranceForYear(int $year): int
    {
        return (int) $this->payments()
            ->whereYear('payment_date', $year)
            ->sum('insurance_amount');
    }

    /**
     * Capital restant dû à la fin d'une année donnée.
     */
    public function getRemainingCapitalAtEndOfYear(int $year): int
    {
        // reorder() : la relation trie déjà par month_number ASC, et ce tri passerait avant
        // les orderByDesc() ci-dessous — first() renverrait alors toujours l'échéance n° 1.
        $lastPayment = $this->payments()
            ->reorder()
            ->whereYear('payment_date', '<=', $year)
            ->orderByDesc('payment_date')
            ->orderByDesc('month_number')
            ->first();

        return $lastPayment?->remaining_capital ?? $this->amount;
    }

    /**
     * Capital restant dû juste AVANT une date donnée — utilisé pour le remboursement
     * anticipé des frais d'emprunt (BOI-BIC-CHG-20-30-40 § 120-130) : la dernière échéance
     * strictement antérieure à la date, ou le capital initial si elle précède la toute
     * première échéance (ou si l'emprunt ne porte encore aucun tableau).
     */
    public function capitalOutstandingBefore(\Carbon\Carbon $date): int
    {
        $lastPayment = $this->payments()
            ->reorder()
            ->where('payment_date', '<', $date->toDateString())
            ->orderByDesc('payment_date')
            ->orderByDesc('month_number')
            ->first();

        return $lastPayment?->remaining_capital ?? $this->amount;
    }

    // -------------------------------------------------------------------------
    // Query scopes
    // -------------------------------------------------------------------------

    /**
     * Emprunts actifs (non remboursés intégralement).
     */
    public function scopeActive(\Illuminate\Database\Eloquent\Builder $query): void
    {
        // Date de fin calculée en SQL : DATE_ADD n'existe qu'en MySQL, SQLite et
        // PostgreSQL ont chacun leur syntaxe.
        // Dernière échéance, comme Loan::paymentDate() : start_date + durée sans 1re
        // échéance saisie, sinon 1re échéance + (durée - 1) mois (issue #31).
        $endDate = match ($query->getConnection()->getDriverName()) {
            'sqlite' => "CASE WHEN first_payment_date IS NULL"
                . " THEN date(start_date, '+' || duration_months || ' months')"
                . " ELSE date(first_payment_date, '+' || (duration_months - 1) || ' months') END",
            'pgsql' => 'CASE WHEN first_payment_date IS NULL'
                . ' THEN (start_date + make_interval(months => duration_months))::date'
                . ' ELSE (first_payment_date + make_interval(months => duration_months - 1))::date END',
            default => 'CASE WHEN first_payment_date IS NULL'
                . ' THEN DATE_ADD(start_date, INTERVAL duration_months MONTH)'
                . ' ELSE DATE_ADD(first_payment_date, INTERVAL (duration_months - 1) MONTH) END',
        };

        $query->where('start_date', '<=', now()->toDateString())
              ->where(function ($q) use ($endDate) {
                  $q->whereRaw("{$endDate} >= ?", [now()->toDateString()])
                    ->orWhereDoesntHave('payments', function ($pq) {
                        $pq->where('remaining_capital', 0);
                    });
              });
    }

    // -------------------------------------------------------------------------
    // Relations
    // -------------------------------------------------------------------------

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(LoanPayment::class)->orderBy('month_number');
    }

    /**
     * Changements d'assurance EN COURS DE PRÊT (délégation, OP 3010), triés par date
     * d'effet. Ne comprend PAS l'assurance initiale : elle reste sur les colonnes propres
     * de l'emprunt (`insurance_type`/`insurance_monthly`/`insurance_rate`).
     */
    public function insurancePeriods(): HasMany
    {
        return $this->hasMany(LoanInsurancePeriod::class)->orderBy('effective_date');
    }
}
