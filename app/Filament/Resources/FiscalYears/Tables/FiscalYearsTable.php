<?php

namespace App\Filament\Resources\FiscalYears\Tables;

use App\Filament\Actions\RecordTransmissionAction;
use App\Models\FiscalYear;
use App\Services\BadgeService;
use App\Services\FecService;
use App\Services\FiscalYearService;
use App\Services\TaxReturnService;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class FiscalYearsTable
{
    /**
     * Couleur du badge de report selon l'état de la chaîne.
     */
    private static function getChainStatusColor(FiscalYear $record): string
    {
        if ((int) $record->deferred_depreciation === 0) {
            return 'gray';
        }

        // Vérifier si N+1 existe et est synchronisé
        $next = FiscalYear::withoutGlobalScopes()
            ->where('user_id', $record->user_id)
            ->where('year', $record->year + 1)
            ->first();

        if (! $next) {
            return 'warning'; // N+1 n'existe pas encore
        }

        if ((int) $next->previous_deferred !== (int) $record->deferred_depreciation) {
            return 'danger'; // Désynchronisé
        }

        return 'success'; // Chaîne cohérente
    }

    /**
     * Tooltip expliquant l'état de la chaîne de report.
     */
    private static function getChainTooltip(FiscalYear $record): ?string
    {
        if ((int) $record->deferred_depreciation === 0) {
            return null;
        }

        $next = FiscalYear::withoutGlobalScopes()
            ->where('user_id', $record->user_id)
            ->where('year', $record->year + 1)
            ->first();

        if (! $next) {
            return 'L\'exercice ' . ($record->year + 1) . ' n\'existe pas encore — le report sera appliqué à sa création.';
        }

        if ((int) $next->previous_deferred !== (int) $record->deferred_depreciation) {
            return 'Désynchronisé : ' . ($record->year + 1) . ' attend '
                . number_format($next->previous_deferred / 100, 0, ',', ' ') . ' € mais devrait recevoir '
                . number_format($record->deferred_depreciation / 100, 0, ',', ' ') . ' €. Recalculez la chaîne.';
        }

        return 'Report correctement propagé vers ' . ($record->year + 1) . '.';
    }

    /**
     * Infobulle du badge « reprise » : ce qui a été repris, et d'où.
     *
     * Signale aussi le cas où un exercice N-1 vide vient contredire le solde d'ouverture :
     * c'est ainsi qu'un report se perd sans que personne ne le voie.
     */
    private static function getOpeningTooltip(FiscalYear $record): ?string
    {
        if (! $record->hasOpeningBalances()) {
            return null;
        }

        $parts = [];

        if ((int) $record->opening_deferred_depreciation > 0) {
            $parts[] = 'amortissements différés repris : '
                . number_format($record->opening_deferred_depreciation / 100, 0, ',', ' ') . ' €';
        }

        if ($record->openingDeficitsTotal() > 0) {
            $parts[] = 'déficits repris : '
                . number_format($record->openingDeficitsTotal() / 100, 0, ',', ' ') . ' €';
        }

        if ($record->opening_source !== null) {
            $parts[] = 'source : '
                . strtolower(FiscalYear::openingSourceLabels()[$record->opening_source] ?? $record->opening_source);
        }

        $tooltip = 'Exercice de reprise — ' . implode(', ', $parts) . '.';

        $warning = app(FiscalYearService::class)->openingBalanceWarning($record);

        return $warning === null ? $tooltip : $tooltip . ' ⚠️ ' . $warning;
    }

    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('year')
                    ->label('Année')
                    ->sortable(),
                TextColumn::make('status')
                    ->label('Statut')
                    ->formatStateUsing(fn ($state) => FiscalYear::statusLabels()[$state] ?? $state)
                    ->badge()
                    ->color(fn ($state) => $state === 'closed' ? 'success' : 'warning'),
                // Une liasse générée n'est pas une liasse déposée : c'est la seule colonne qui
                // le dise. Elle ne se remplit que par la saisie de l'utilisateur (action « Dépôt »).
                TextColumn::make('transmitted_at')
                    ->visibleFrom('lg')
                    ->label('Dépôt')
                    ->badge()
                    ->state(fn (FiscalYear $record) => $record->transmitted_at === null ? null : 'Déposée')
                    ->color('success')
                    ->icon('heroicon-o-paper-airplane')
                    ->tooltip(fn (FiscalYear $record) => $record->transmissionSummary())
                    ->placeholder('—'),
                TextColumn::make('opening_source')
                    ->visibleFrom('lg')
                    ->label('Reprise')
                    ->badge()
                    ->state(fn (FiscalYear $record) => $record->hasOpeningBalances() ? 'Reprise' : null)
                    ->color(fn (FiscalYear $record) => app(FiscalYearService::class)->openingBalanceWarning($record) === null
                        ? 'info'
                        : 'danger')
                    ->icon('heroicon-o-arrow-down-on-square')
                    ->tooltip(fn (FiscalYear $record) => self::getOpeningTooltip($record))
                    ->placeholder('—'),
                TextColumn::make('total_income')
                    ->state(fn (FiscalYear $record) => self::current($record)->total_income)
                    ->visibleFrom('md')
                    ->label('Recettes')
                    ->formatStateUsing(fn ($state) => number_format($state / 100, 0, ',', ' ') . ' €')
                    ->sortable(),
                TextColumn::make('total_expenses')
                    ->state(fn (FiscalYear $record) => self::current($record)->total_expenses)
                    ->visibleFrom('md')
                    ->label('Charges')
                    ->formatStateUsing(fn ($state) => number_format($state / 100, 0, ',', ' ') . ' €')
                    ->sortable(),
                TextColumn::make('capped_depreciation')
                    ->state(fn (FiscalYear $record) => self::current($record)->capped_depreciation)
                    ->visibleFrom('lg')
                    ->label('Amort. déduits')
                    ->formatStateUsing(fn ($state) => number_format($state / 100, 0, ',', ' ') . ' €')
                    ->sortable(),
                TextColumn::make('previous_deferred')
                    ->state(fn (FiscalYear $record) => self::current($record)->previous_deferred)
                    ->visibleFrom('lg')
                    ->label('Report N−1')
                    ->formatStateUsing(fn ($state) => $state > 0 ? '← ' . number_format($state / 100, 0, ',', ' ') . ' €' : '—')
                    ->color('gray')
                    ->sortable(),
                TextColumn::make('deferred_depreciation')
                    ->state(fn (FiscalYear $record) => self::current($record)->deferred_depreciation)
                    ->visibleFrom('lg')
                    ->label('Différé → N+1')
                    ->formatStateUsing(fn ($state) => $state > 0 ? number_format($state / 100, 0, ',', ' ') . ' € →' : '—')
                    ->color(fn (FiscalYear $record) => self::getChainStatusColor($record))
                    ->tooltip(fn (FiscalYear $record) => self::getChainTooltip($record))
                    ->sortable(),
                TextColumn::make('fiscal_result')
                    ->state(fn (FiscalYear $record) => self::current($record)->fiscal_result)
                    ->label('Résultat fiscal')
                    ->formatStateUsing(fn ($state) => number_format($state / 100, 0, ',', ' ') . ' €')
                    ->color(fn ($state) => $state > 0 ? 'warning' : 'success')
                    ->weight('bold')
                    ->sortable(),
            ])
            ->reorderableColumns()
            ->defaultSort('year', 'desc')
            ->recordActions([
                // Regroupées derrière « ⋮ » : deux actions en clair élargissaient la table
                // au-delà de l'écran d'un téléphone (OP #1252).
                ActionGroup::make([
                    Action::make('calculate')
                        ->label('Calculer')
                        ->icon('heroicon-o-calculator')
                        ->color('info')
                        ->visible(fn (FiscalYear $record) => $record->status !== FiscalYear::STATUS_CLOSED)
                        ->action(function (FiscalYear $record) {
                            app(FiscalYearService::class)->calculate($record);
                            Notification::make()
                                ->title('Exercice ' . $record->year . ' recalculé')
                                ->body('Résultat fiscal : ' . number_format($record->fresh()->fiscal_result / 100, 0, ',', ' ') . ' €')
                                ->success()
                                ->send();
                        }),
                    Action::make('reopen')
                        ->label('Rouvrir')
                        ->icon('heroicon-o-lock-open')
                        ->color('warning')
                        ->visible(fn (FiscalYear $record) => $record->status === FiscalYear::STATUS_CLOSED)
                        ->requiresConfirmation()
                        ->modalHeading('Rouvrir l\'exercice')
                        ->modalDescription('L\'exercice repassera en brouillon et pourra être recalculé. Les exercices suivants seront recalculés automatiquement si nécessaire.')
                        ->action(function (FiscalYear $record) {
                            $record->update(['status' => FiscalYear::STATUS_DRAFT]);
                            Notification::make()
                                ->title('Exercice ' . $record->year . ' rouvert')
                                ->body('L\'exercice est maintenant en brouillon.')
                                ->success()
                                ->send();
                        }),
                    Action::make('pdf')
                        ->label('PDF')
                        ->icon('heroicon-o-document-arrow-down')
                        ->color('success')
                        ->action(function (FiscalYear $record, $livewire) {
                            // Produite en mémoire et servie telle quelle : la liasse n'est jamais
                            // déposée sur le disque, où elle restait en clair indéfiniment.
                            $pdf = app(TaxReturnService::class)->renderPdf($record);

                            app(BadgeService::class)->evaluate(auth()->user(), 'tax_return_generated', [
                                'fiscal_year' => $record->year,
                            ]);

                            // Événement navigateur relayé vers le dataLayer GTM (partials/gtm-head).
                            // Payload en tableau : « event: » en argument nommé entrerait en
                            // collision avec le paramètre $event de Livewire dispatch().
                            $livewire->dispatch('analytics', ['event' => 'cerfa_generated', 'fiscal_year' => $record->year]);

                            return response()->streamDownload(
                                fn () => print($pdf),
                                "liasse_fiscale_{$record->year}.pdf"
                            );
                        }),
                    Action::make('fec')
                        ->label('FEC')
                        ->icon('heroicon-o-document-text')
                        ->color('gray')
                        ->action(function (FiscalYear $record, $livewire) {
                            // Un exercice clôturé est exporté depuis ses totaux figés, sans recalcul.
                            if ($record->status !== FiscalYear::STATUS_CLOSED) {
                                app(FiscalYearService::class)->calculate($record);
                            }
                            // Même règle que la liasse : produit en mémoire, jamais posé sur le disque.
                            $fec = app(FecService::class)->render($record);

                            app(BadgeService::class)->evaluate(auth()->user(), 'fec_generated', [
                                'fiscal_year' => $record->year,
                            ]);

                            // Événement navigateur relayé vers le dataLayer GTM (partials/gtm-head)
                            $livewire->dispatch('analytics', ['event' => 'fec_exported', 'fiscal_year' => $record->year]);

                            return response()->streamDownload(
                                fn () => print($fec),
                                "FEC_{$record->year}.txt"
                            );
                        }),
                    RecordTransmissionAction::forTable(),
                ]),
            ])
            ->toolbarActions([
                Action::make('recalculate_chain')
                    ->label('Recalculer la chaîne')
                    ->icon('heroicon-o-arrow-path')
                    ->color('warning')
                    ->requiresConfirmation()
                    ->modalHeading('Recalculer tous les exercices')
                    ->modalDescription('Tous les exercices seront recalculés dans l\'ordre chronologique pour garantir la cohérence des reports d\'amortissements différés.')
                    ->action(function () {
                        $count = app(FiscalYearService::class)->recalculateChain(auth()->user());
                        Notification::make()
                            ->title('Chaîne recalculée')
                            ->body($count . ' exercice(s) recalculé(s) avec succès.')
                            ->success()
                            ->send();
                    }),
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    /**
     * Totaux du jour d'un exercice, ceux de la liasse : les colonnes d'un brouillon gardent le
     * dernier calcul, et rien ne les rafraîchit quand une écriture change. Un seul calcul par
     * ligne affichée ; rien n'est écrit.
     */
    private static function current(FiscalYear $record): FiscalYear
    {
        static $cache = null;
        $cache ??= new \WeakMap;

        return $cache[$record] ??= app(FiscalYearService::class)->withCurrentTotals($record);
    }
}
