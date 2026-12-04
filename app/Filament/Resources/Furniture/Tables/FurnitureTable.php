<?php

namespace App\Filament\Resources\Furniture\Tables;

use App\Enums\TvaRate;
use App\Filament\Tables\Filters\YearFilter;
use App\Models\Furniture;
use App\Models\Property;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;

class FurnitureTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('description')
                    ->label('Description')
                    ->searchable()
                    ->limit(50),
                TextColumn::make('purchase_date')
                    ->visibleFrom('sm')
                    ->label('Date')
                    ->date('d/m/Y')
                    ->sortable(),
                TextColumn::make('amount')
                    ->label('Montant')
                    ->formatStateUsing(fn ($state) => number_format($state / 100, 0, ',', ' ') . ' €')
                    ->sortable(),
                TextColumn::make('duration_years')
                    ->visibleFrom('md')
                    ->label('Durée')
                    ->suffix(' ans')
                    ->sortable(),
                TextColumn::make('annual_depreciation')
                    ->visibleFrom('md')
                    ->label('Amort./an')
                    ->formatStateUsing(fn ($state) => number_format($state / 100, 0, ',', ' ') . ' €')
                    ->sortable(),
                IconColumn::make('is_dedicated')
                    ->visibleFrom('lg')
                    ->label('100%')
                    ->boolean(),
                IconColumn::make('is_second_hand')
                    ->visibleFrom('lg')
                    ->label('Occasion')
                    ->boolean(),
                TextColumn::make('tva_rate')
                    ->visibleFrom('lg')
                    ->label('TVA')
                    ->formatStateUsing(fn ($state) => $state ? (TvaRate::tryFrom($state)?->label() ?? $state) : '—')
                    ->visible(fn () => Property::where('tva_regime', 'liable')->exists()),
                TextColumn::make('property.name')
                    ->visibleFrom('md')
                    ->label('Bien')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('documents_count')
                    ->visibleFrom('md')
                    ->label('Docs')
                    ->counts('documents')
                    ->icon('heroicon-o-paper-clip')
                    ->default(0)
                    ->toggleable(isToggledHiddenByDefault: false),
            ])
            ->reorderableColumns()
            ->defaultSort('purchase_date', 'desc')
            ->filters([
                YearFilter::make('purchase_date', Furniture::class),
                Filter::make('no_documents')
                    ->label('Sans justificatif')
                    ->query(fn ($query) => $query->whereDoesntHave('documents')),
            ])
            ->persistFiltersInSession()
            ->recordActions([EditAction::make()])
            ->toolbarActions([BulkActionGroup::make([DeleteBulkAction::make()])]);
    }
}
