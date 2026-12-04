<?php

namespace App\Models;

use App\Models\Scopes\BelongsToUserThroughLoanScope;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Changement d'assurance emprunteur en cours de prêt (délégation d'assurance, OP 3010).
 *
 * Ne porte QUE les changements APRÈS la mise en place de l'emprunt : l'assurance initiale
 * reste sur `loans.insurance_type`/`insurance_monthly`/`insurance_rate`, inchangées en sens.
 * `LoanService::generateSchedule()` reconstitue la ligne du temps en partant de ces colonnes
 * à `loans.start_date`, puis en appliquant chaque période à partir de sa `effective_date`.
 *
 * @property int             $id
 * @property int             $loan_id
 * @property \Carbon\Carbon  $effective_date
 * @property string          $insurance_type     'fixed' | 'variable' (Loan::INSURANCE_*)
 * @property int             $insurance_monthly  centimes
 * @property string          $insurance_rate     taux annuel (ex : 0.3600 pour 0,36 %)
 */
#[ScopedBy([BelongsToUserThroughLoanScope::class])]
class LoanInsurancePeriod extends Model
{
    protected $fillable = [
        'loan_id',
        'effective_date',
        'insurance_type',
        'insurance_monthly',
        'insurance_rate',
    ];

    protected function casts(): array
    {
        return [
            'effective_date' => 'date',
            'insurance_rate' => 'decimal:4',
        ];
    }

    public function getInsuranceMonthlyEurosAttribute(): string
    {
        return bcdiv((string) $this->insurance_monthly, '100', 2);
    }

    public function loan(): BelongsTo
    {
        return $this->belongsTo(Loan::class);
    }
}
