<?php

namespace App\Filament\Resources\Properties\Tables;

use App\Models\Property;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class PropertiesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label('Nom')
                    ->searchable(),
                TextColumn::make('city')
                    ->visibleFrom('sm')
                    ->label('Ville')
                    ->searchable(),
                TextColumn::make('type')
                    ->visibleFrom('md')
                    ->label('Type')
                    ->formatStateUsing(fn ($state) => Property::typeLabels()[$state] ?? $state),
                TextColumn::make('total_area')
                    ->visibleFrom('lg')
                    ->label('Surface totale')
                    ->suffix(' m²')
                    ->sortable(),
                TextColumn::make('rented_area')
                    ->visibleFrom('lg')
                    ->label('Surface louée')
                    ->suffix(' m²')
                    ->sortable(),
                TextColumn::make('acquisition_price')
                    ->visibleFrom('md')
                    ->label('Prix d\'achat')
                    ->formatStateUsing(fn ($state) => number_format($state / 100, 0, ',', ' ') . ' €')
                    ->sortable(),
                TextColumn::make('market_value')
                    ->visibleFrom('lg')
                    ->label('Valeur vénale')
                    ->formatStateUsing(fn ($state) => $state ? number_format($state / 100, 0, ',', ' ') . ' €' : '—')
                    ->sortable(),
                TextColumn::make('rental_type')
                    ->visibleFrom('lg')
                    ->label('Location')
                    ->formatStateUsing(fn ($state) => Property::rentalTypeLabels()[$state] ?? $state),
                TextColumn::make('tva_regime')
                    ->visibleFrom('lg')
                    ->label('TVA')
                    ->formatStateUsing(fn ($state) => $state === 'liable' ? 'Assujetti' : 'Exempt')
                    ->badge()
                    ->color(fn ($state) => $state === 'liable' ? 'warning' : 'gray')
                    ->visible(fn () => Property::where('tva_regime', 'liable')->exists()),
                TextColumn::make('residence_situation')
                    ->visibleFrom('lg')
                    ->label('Situation')
                    ->formatStateUsing(fn ($state) => match ($state) {
                        Property::RESIDENCE_PART_OF_RESIDENCE => 'Pièce(s) de la RP',
                        Property::RESIDENCE_INDEPENDENT_UNIT => 'Logement indépendant',
                        default => 'Distinct',
                    })
                    ->badge()
                    ->color(fn ($state) => $state === Property::RESIDENCE_SEPARATE ? 'gray' : 'info'),
            ])
            ->reorderableColumns()
            ->filters([])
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
