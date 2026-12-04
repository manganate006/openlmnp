<?php

namespace App\Filament\Resources\Expenses\Tables;

use App\Enums\TvaRate;
use App\Filament\Actions\DuplicateExpenseAction;
use App\Filament\Actions\GenerateOccurrencesAction;
use App\Filament\Tables\Filters\YearFilter;
use App\Models\Expense;
use App\Models\Property;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;

class ExpensesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('expense_date')
                    ->label('Date')
                    ->date('d/m/Y')
                    ->sortable(),
                TextColumn::make('category')
                    ->label('Catégorie')
                    ->formatStateUsing(fn ($state) => Expense::categoryLabels()[$state] ?? $state)
                    ->searchable(),
                TextColumn::make('description')
                    ->label('Description')
                    ->searchable()
                    ->limit(50),
                TextColumn::make('amount')
                    ->label('Montant TTC')
                    ->formatStateUsing(fn ($state) => number_format($state / 100, 2, ',', ' ') . ' €')
                    // Une régularisation (avoir, OP 3011) se repère d'un coup d'œil dans
                    // la liste, sans colonne supplémentaire : le signe le dit déjà.
                    ->color(fn ($state) => $state < 0 ? 'warning' : null)
                    ->sortable(),
                IconColumn::make('is_dedicated')
                    ->label('100%')
                    ->boolean(),
                TextColumn::make('business_use_bp')
                    ->label('Usage')
                    ->formatStateUsing(fn ($state) => Expense::formatUsagePercent((int) $state) . ' %')
                    ->placeholder('—')
                    ->toggleable(),
                TextColumn::make('recurring_type')
                    ->label('Récurrence')
                    ->formatStateUsing(fn ($state) => Expense::recurringLabels()[$state] ?? $state),
                TextColumn::make('tva_rate')
                    ->label('TVA')
                    ->formatStateUsing(fn ($state) => $state ? (TvaRate::tryFrom($state)?->label() ?? $state) : '—')
                    ->visible(fn () => Property::where('tva_regime', 'liable')->exists()),
                TextColumn::make('amount_tva')
                    ->label('TVA déductible')
                    ->formatStateUsing(fn ($state) => $state ? number_format($state / 100, 2, ',', ' ') . ' €' : '—')
                    ->visible(fn () => Property::where('tva_regime', 'liable')->exists()),
                TextColumn::make('property.name')
                    ->label('Bien')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('documents_count')
                    ->label('Docs')
                    ->counts('documents')
                    ->icon('heroicon-o-paper-clip')
                    ->default(0)
                    ->toggleable(isToggledHiddenByDefault: false),
            ])
            ->reorderableColumns()
            ->defaultSort('expense_date', 'desc')
            ->filters([
                YearFilter::make('expense_date', Expense::class),
                Filter::make('no_documents')
                    ->label('Sans justificatif')
                    ->query(fn ($query) => $query->whereDoesntHave('documents')),
            ])
            ->persistFiltersInSession()
            ->recordActions([
                // Regroupées derrière un « ⋮ » : à trois actions en clair, la colonne
                // faisait 390 px et poussait le tableau à 1 134 px pour un écran de
                // téléphone de 361 px — « Générer les échéances » sortait de l'écran.
                // La découverte de la génération ne repose donc PAS sur cette colonne :
                // elle passe par le helperText du formulaire, la fiche d'aide, et
                // l'invitation posée à l'enregistrement.
                ActionGroup::make([
                    GenerateOccurrencesAction::make(),
                    DuplicateExpenseAction::make(),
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
