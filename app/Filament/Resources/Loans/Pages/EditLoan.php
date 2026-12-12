<?php

namespace App\Filament\Resources\Loans\Pages;

use App\Filament\Resources\Loans\LoanResource;
use App\Models\Loan;
use App\Services\FiscalYearService;
use App\Services\LoanService;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

class EditLoan extends EditRecord
{
    protected static string $resource = LoanResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('back')
                ->label('Retour')
                ->icon('heroicon-o-arrow-left')
                ->color('gray')
                ->url(static::$resource::getUrl()),
            DeleteAction::make(),
        ];
    }

    /**
     * Un changement de taux, de durée, de dates, de mensualité ou d'assurance invalide le
     * tableau théorique : on le régénère, comme l'outil MCP update_loan. Sans cela,
     * l'emprunt modifié gardait les échéances de ses anciennes conditions (constaté en
     * traitant l'issue #31). Un tableau importé de la banque reste protégé.
     */
    protected function afterSave(): void
    {
        /** @var Loan $loan */
        $loan = $this->record;

        if (! $loan->wasChanged(Loan::AMORTIZATION_FIELDS)) {
            return;
        }

        if ($loan->hasImportedSchedule()) {
            Notification::make()
                ->warning()
                ->title('Tableau de la banque conservé')
                ->body('Cet emprunt porte le tableau importé de votre banque : il n\'a pas été recalculé. Pour repartir du tableau théorique, utilisez « Recalculer le tableau théorique » sur la page de détail.')
                ->send();

            return;
        }

        app(LoanService::class)->generateSchedule($loan);

        // Les exercices figent leurs totaux (données dérivées stockées) : sans ce recalcul,
        // les brouillons garderaient les intérêts de l'ancien tableau.
        if ($loan->property?->user_id !== null) {
            app(FiscalYearService::class)->recalculateDrafts($loan->property->user_id);
        }
    }

    /** Retour à la liste après « Enregistrer » (#16), comme EditExpense. */
    protected function getRedirectUrl(): ?string
    {
        return static::$resource::getUrl();
    }
}
