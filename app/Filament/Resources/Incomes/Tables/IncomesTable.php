<?php

namespace App\Filament\Resources\Incomes\Tables;

use App\Enums\TvaRate;
use App\Filament\Tables\Filters\YearFilter;
use App\Models\Income;
use App\Models\Property;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class IncomesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('income_date')
                    ->label('Date')
                    ->date('d/m/Y')
                    ->sortable(),
                TextColumn::make('guest_name')
                    ->visibleFrom('sm')
                    ->label('Client')
                    ->searchable(),
                TextColumn::make('amount')
                    ->label('Montant')
                    ->formatStateUsing(fn ($state) => number_format($state / 100, 2, ',', ' ') . ' €')
                    ->sortable(),
                TextColumn::make('platform_fee')
                    ->visibleFrom('md')
                    ->label('Commission')
                    ->formatStateUsing(fn ($state) => number_format($state / 100, 2, ',', ' ') . ' €')
                    ->sortable(),
                TextColumn::make('nature')
                    ->visibleFrom('sm')
                    ->label('Nature')
                    ->formatStateUsing(fn ($state) => Income::natureLabels()[$state] ?? $state)
                    ->badge()
                    ->color(fn ($state) => $state === Income::NATURE_PRIVATE_USE ? 'warning' : 'gray'),
                TextColumn::make('source')
                    ->visibleFrom('md')
                    ->label('Source')
                    ->formatStateUsing(fn ($state) => Income::sourceLabels()[$state] ?? $state)
                    ->searchable(),
                TextColumn::make('checkin_date')
                    ->visibleFrom('lg')
                    ->label('Arrivée')
                    ->date('d/m/Y')
                    ->sortable(),
                TextColumn::make('checkout_date')
                    ->visibleFrom('lg')
                    ->label('Départ')
                    ->date('d/m/Y')
                    ->sortable(),
                TextColumn::make('tva_rate')
                    ->visibleFrom('lg')
                    ->label('TVA')
                    ->formatStateUsing(fn ($state) => $state ? (TvaRate::tryFrom($state)?->label() ?? $state) : '—')
                    ->visible(fn () => Property::where('tva_regime', 'liable')->exists()),
                TextColumn::make('tva_collected')
                    ->visibleFrom('lg')
                    ->label('TVA collectée')
                    ->formatStateUsing(fn ($state) => $state ? number_format($state / 100, 2, ',', ' ') . ' €' : '—')
                    ->visible(fn () => Property::where('tva_regime', 'liable')->exists()),
                TextColumn::make('property.name')
                    ->visibleFrom('md')
                    ->label('Bien')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->reorderableColumns()
            ->defaultSort('income_date', 'desc')
            ->filters([YearFilter::make('income_date', Income::class)])
            ->persistFiltersInSession()
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
