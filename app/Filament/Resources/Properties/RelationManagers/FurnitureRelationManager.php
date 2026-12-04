<?php

namespace App\Filament\Resources\Properties\RelationManagers;

use App\Filament\Resources\Furniture\Schemas\FurnitureForm;
use App\Filament\Tables\Filters\YearFilter;
use App\Models\Furniture;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class FurnitureRelationManager extends RelationManager
{
    protected static string $relationship = 'furniture';
    protected static ?string $title = 'Mobilier & Équipements';
    protected static ?string $modelLabel = 'mobilier';

    public function form(Schema $schema): Schema
    {
        return FurnitureForm::configure($schema);
    }

    public function table(Table $table): Table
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
                TextColumn::make('documents_count')
                    ->visibleFrom('md')
                    ->label('Docs')
                    ->counts('documents')
                    ->icon('heroicon-o-paper-clip')
                    ->default(0),
            ])
            ->reorderableColumns()
            ->defaultSort('purchase_date', 'desc')
            ->filters([YearFilter::make('purchase_date', Furniture::class)])
            ->persistFiltersInSession()
            ->recordActions([EditAction::make(), DeleteAction::make()])
            ->headerActions([CreateAction::make()]);
    }
}
