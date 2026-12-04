<?php

namespace App\Filament\Resources\Loans\Tables;

use App\Filament\Pages\LoanDetail;
use App\Models\Loan;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class LoansTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('property.name')
                    ->visibleFrom('md')
                    ->label('Bien')
                    ->searchable(),
                TextColumn::make('bank_name')
                    ->label('Banque')
                    ->searchable(),
                TextColumn::make('amount')
                    ->label('Montant emprunté')
                    ->formatStateUsing(fn ($state) => number_format($state / 100, 0, ',', ' ') . ' €')
                    ->sortable(),
                TextColumn::make('annual_rate')
                    ->visibleFrom('sm')
                    ->label('Taux')
                    ->suffix(' %')
                    ->sortable(),
                TextColumn::make('duration_months')
                    ->visibleFrom('md')
                    ->label('Durée')
                    ->formatStateUsing(fn ($state) => intdiv($state, 12) . ' ans')
                    ->sortable(),
                TextColumn::make('start_date')
                    ->visibleFrom('lg')
                    ->label('Début')
                    ->date('d/m/Y')
                    ->sortable(),
                TextColumn::make('monthly_payment')
                    ->visibleFrom('sm')
                    ->label('Mensualité')
                    ->formatStateUsing(fn ($state) => $state > 0 ? number_format($state / 100, 2, ',', ' ') . ' €' : '—')
                    ->sortable(),
                // Assurance APPLICABLE AUJOURD'HUI (Loan::currentInsurance(), OP 3010) :
                // après une délégation, la liste doit refléter la dernière en date, pas
                // l'assurance initiale saisie à la création.
                TextColumn::make('insurance')
                    ->label('Assurance')
                    ->state(function (Loan $record): string {
                        $current = $record->currentInsurance();

                        return $current['type'] === Loan::INSURANCE_VARIABLE
                            ? $current['rate'] . ' %/an'
                            : number_format($current['monthly'] / 100, 2, ',', ' ') . ' €/mois';
                    })
                    ->visibleFrom('lg')
                    ->toggleable(),
                TextColumn::make('fees_amount')
                    ->label('Frais d\'emprunt')
                    ->formatStateUsing(fn ($state) => $state > 0 ? number_format($state / 100, 2, ',', ' ') . ' €' : '—')
                    ->visibleFrom('lg')
                    ->toggleable()
                    ->sortable(),
                IconColumn::make('is_dedicated')
                    ->visibleFrom('lg')
                    ->label('Dédié')
                    ->boolean(),
            ])
            ->reorderableColumns()
            ->filters([])
            ->recordActions([
                // Regroupées derrière « ⋮ » : deux actions en clair élargissaient la table
                // au-delà de l'écran d'un téléphone (OP #1252).
                ActionGroup::make([
                    Action::make('detail')
                        ->label('Détail')
                        ->icon(Heroicon::OutlinedTableCells)
                        ->color('gray')
                        ->url(fn ($record) => LoanDetail::getUrl(['loanId' => $record->id])),
                    EditAction::make(),
                ]),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
