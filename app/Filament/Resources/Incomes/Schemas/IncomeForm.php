<?php

namespace App\Filament\Resources\Incomes\Schemas;

use App\Enums\TvaRate;
use App\Filament\Schemas\DocumentsSection;
use App\Helpers\TvaHelper;
use App\Models\Income;
use App\Models\Property;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class IncomeForm
{
    private static function isPropertyTvaLiable(?int $propertyId): bool
    {
        if (! $propertyId) {
            return false;
        }

        return Property::find($propertyId)?->isTvaLiable() ?? false;
    }

    private static function isPrivateUse(callable $get): bool
    {
        return $get('nature') === Income::NATURE_PRIVATE_USE;
    }

    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Recette')
                    ->icon('heroicon-o-banknotes')
                    ->schema([
                        Select::make('property_id')
                            ->label('Bien')
                            ->relationship('property', 'name')
                            ->required()
                            ->preload()
                            ->live()
                            ->default(fn () => ($ids = Property::where('user_id', auth()->id())->pluck('id'))->count() === 1 ? $ids->first() : null),
                        Select::make('nature')
                            ->label('Nature de la recette')
                            ->options(Income::natureLabels())
                            ->required()
                            ->default(Income::NATURE_RENT)
                            ->live()
                            ->hintIcon('heroicon-o-question-mark-circle', tooltip: 'Un loyer est versé par un voyageur ou un locataire. L\'occupation personnelle est l\'avantage en nature retenu quand vous occupez vous-même, à titre privé, un bien inscrit au bilan.'),
                        Grid::make(2)->schema([
                            DatePicker::make('income_date')
                                ->label('Date')
                                ->required()
                                ->displayFormat('d/m/Y')
                                ->default(now()),
                            Select::make('source')
                                ->label('Source')
                                ->options(Income::sourceLabels())
                                ->required(fn (callable $get) => ! static::isPrivateUse($get))
                                ->default('airbnb')
                                ->live()
                                ->visible(fn (callable $get) => ! static::isPrivateUse($get))
                                ->hintIcon('heroicon-o-question-mark-circle', tooltip: 'Plateforme ou mode de location utilisé'),
                        ]),
                        // Un loyer généré par un bail (issue #24) le dit, avec sa part de
                        // charges : elle n'est pas saisissable, le montant les inclut déjà.
                        Placeholder::make('lease_info')
                            ->label('Bail')
                            ->content(fn (?Income $record): string => static::leaseSummary($record))
                            ->visible(fn (?Income $record): bool => $record?->lease_id !== null),
                        DatePicker::make('paid_date')
                            ->label('Encaissé le')
                            ->displayFormat('d/m/Y')
                            ->helperText('Pour mémoire. Aucun calcul ne la lit : la recette compte à sa date, celle de l\'échéance pour un loyer.')
                            ->visible(fn (callable $get): bool => ! static::isPrivateUse($get) && in_array(
                                $get('source'),
                                [Income::SOURCE_DIRECT, Income::SOURCE_LEASE_RENT],
                                true,
                            )),
                        Grid::make(3)->schema([
                            TextInput::make('amount')
                                ->label(fn (callable $get) => static::isPrivateUse($get)
                                    ? 'Valeur locative'
                                    : (static::isPropertyTvaLiable($get('property_id')) ? 'Montant loyer TTC' : 'Montant loyer'))
                                ->suffix('€')
                                ->required()
                                ->numeric()
                                ->step(0.01)
                                ->live(onBlur: true)
                                ->formatStateUsing(fn ($state) => $state ? number_format($state / 100, 2, '.', '') : null)
                                ->dehydrateStateUsing(fn ($state) => (int) round(((float) $state) * 100))
                                ->hintIcon('heroicon-o-question-mark-circle', tooltip: fn (callable $get) => static::isPrivateUse($get)
                                    ? 'Aucun encaissement : ce montant est un produit, porté au compte de l\'exploitant'
                                    : 'Montant brut perçu du locataire, avant déduction de la commission')
                                ->helperText(fn (callable $get) => static::isPrivateUse($get)
                                    ? 'Valeur locative réelle des périodes d\'occupation personnelle, à documenter (par exemple vos propres tarifs de saison pour une durée équivalente) : voir l\'aide.'
                                    : null),
                            TextInput::make('platform_fee')
                                ->label('Commission plateforme')
                                ->suffix('€')
                                ->numeric()
                                ->step(0.01)
                                ->default(0)
                                ->visible(fn (callable $get) => ! static::isPrivateUse($get))
                                ->formatStateUsing(fn ($state) => $state ? number_format($state / 100, 2, '.', '') : '0')
                                ->dehydrateStateUsing(fn ($state) => (int) round(((float) $state) * 100))
                                ->hintIcon('heroicon-o-question-mark-circle', tooltip: 'Commission prélevée par la plateforme, telle qu\'elle figure sur votre relevé (son taux varie d\'une plateforme à l\'autre). Déduite automatiquement du calcul fiscal.'),
                            TextInput::make('tourist_tax')
                                ->label('Taxe de séjour')
                                ->suffix('€')
                                ->numeric()
                                ->step(0.01)
                                ->default(0)
                                ->visible(fn (callable $get) => ! static::isPrivateUse($get))
                                ->formatStateUsing(fn ($state) => $state ? number_format($state / 100, 2, '.', '') : '0')
                                ->dehydrateStateUsing(fn ($state) => (int) round(((float) $state) * 100))
                                ->hintIcon('heroicon-o-question-mark-circle', tooltip: 'Non imposable. Collectée pour la commune, pas incluse dans vos recettes.'),
                        ]),
                        Grid::make(2)
                            ->schema([
                                Select::make('tva_rate')
                                    ->label('Taux de TVA')
                                    ->options(TvaRate::options())
                                    ->required()
                                    ->default(TvaRate::Reduced10->value)
                                    ->live(),
                                Placeholder::make('tva_preview')
                                    ->label('Décomposition TVA')
                                    ->content(function (callable $get) {
                                        $amount = (float) ($get('amount') ?? 0);
                                        $rate = (int) ($get('tva_rate') ?? 0);
                                        if ($amount <= 0 || $rate <= 0) {
                                            return '—';
                                        }
                                        $ttcCents = (int) round($amount * 100);
                                        $result = TvaHelper::fromTtc($ttcCents, $rate);

                                        return 'HT : ' . number_format($result['ht'] / 100, 2, ',', ' ') . ' € · TVA collectée : ' . number_format($result['tva'] / 100, 2, ',', ' ') . ' €';
                                    }),
                            ])
                            // L'occupation personnelle n'est jamais soumise à la TVA
                            // (exonérée) : Income::booted() le force de toute façon, mais le
                            // champ n'a pas lieu d'être proposé.
                            ->visible(fn (callable $get) => ! static::isPrivateUse($get) && static::isPropertyTvaLiable($get('property_id'))),
                    ]),

                Section::make('Réservation')
                    ->icon('heroicon-o-calendar')
                    ->collapsed()
                    ->schema([
                        TextInput::make('guest_name')
                            ->label('Nom du client')
                            ->visible(fn (callable $get) => ! static::isPrivateUse($get)),
                        TextInput::make('reservation_ref')
                            ->label('Référence réservation')
                            ->visible(fn (callable $get) => ! static::isPrivateUse($get))
                            ->hintIcon('heroicon-o-question-mark-circle', tooltip: 'Code de confirmation Airbnb. Sert à éviter les doublons lors de l\'import CSV.'),
                        Grid::make(2)->schema([
                            DatePicker::make('checkin_date')
                                ->label('Arrivée')
                                ->displayFormat('d/m/Y'),
                            DatePicker::make('checkout_date')
                                ->label('Départ')
                                ->displayFormat('d/m/Y'),
                        ])
                            ->visible(fn (callable $get) => ! static::isPrivateUse($get)),
                        Textarea::make('notes')
                            ->label('Notes')
                            ->rows(2)
                            ->columnSpanFull(),
                    ]),

                DocumentsSection::make(),
            ]);
    }

    private static function leaseSummary(?Income $record): string
    {
        $lease = $record?->lease;

        if ($lease === null) {
            return '';
        }

        $summary = 'Loyer du bail de ' . $lease->tenant_name . ', commencé le ' . $lease->start_date->format('d/m/Y');

        if ((int) $record->charges_amount > 0) {
            $summary .= ', dont ' . TvaHelper::formatEuros((int) $record->charges_amount) . ' de charges';
        }

        return $summary . '.';
    }
}
