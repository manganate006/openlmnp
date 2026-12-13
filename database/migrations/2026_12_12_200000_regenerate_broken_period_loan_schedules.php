<?php

use App\Models\Loan;
use App\Services\FiscalYearService;
use App\Services\LoanService;
use Illuminate\Database\Migrations\Migration;

/**
 * Issue #32 : la 2.6.0 comptait les intérêts d'une 1re période brisée au taux annuel sur
 * 365 jours, la 2.6.1 les compte comme les banques (un mois d'intérêts au prorata des jours).
 * Les tableaux sont stockés en base : ceux des emprunts saisis avec une date de 1re échéance
 * sont régénérés ici, puis les exercices en brouillon de leurs propriétaires recalculés.
 *
 * Jamais un tableau importé de la banque (`generateSchedule()` le refuse sans `$force`),
 * jamais un exercice clôturé (`recalculateDrafts()` ne les touche pas). Rien à défaire au
 * `down()` : un tableau théorique se recalcule à chaque modification de l'emprunt.
 */
return new class extends Migration
{
    public function up(): void
    {
        $loans = Loan::withoutGlobalScopes()->with(['property' => fn ($q) => $q->withoutGlobalScopes()])->whereNotNull('first_payment_date')->get();

        if ($loans->isEmpty()) {
            return;
        }

        $loanService = app(LoanService::class);
        $owners = [];

        foreach ($loans as $loan) {
            if ($loanService->generateSchedule($loan) && $loan->property !== null) {
                $owners[$loan->property->user_id] = true;
            }
        }

        $fiscalYears = app(FiscalYearService::class);
        foreach (array_keys($owners) as $userId) {
            $fiscalYears->recalculateDrafts($userId);
        }
    }

    public function down(): void
    {
    }
};
