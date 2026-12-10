<?php

namespace App\Filament\Schemas;

use App\Filament\Resources\Expenses\Schemas\ExpenseForm;
use App\Filament\Resources\Furniture\Schemas\FurnitureForm;
use App\Filament\Resources\PropertyWorks\Schemas\PropertyWorkForm;
use App\Enums\TvaRate;
use App\Models\Income;
use App\Models\Lease;
use App\Models\Loan;
use App\Services\Ai\Analysis\AnalysisResult;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

/**
 * Formulaire de relecture d'une proposition d'analyse.
 *
 * Les champs sont ceux des formulaires de saisie ordinaires — `ExpenseForm::fields()`
 * et consorts — pour qu'une modification faite là-bas se retrouve ici sans double
 * maintenance. On leur ajoute seulement un INDICATEUR DE CONFIANCE et l'extrait du
 * document (« Lu : … »), les deux seules choses qui distinguent cet écran.
 *
 * Le bien n'est pas un select : il a été choisi à l'étape du dépôt. Il reste dans
 * l'état sous forme de champ caché, car les formulaires existants l'interrogent
 * (`$get('property_id')`) pour savoir si le bien est assujetti à la TVA.
 */
class AnalysisPreview
{
    /** Seuils d'affichage de la confiance (CDC § 3.1). */
    private const HIGH = 0.85;
    private const MEDIUM = 0.6;

    /**
     * Construit le schéma de relecture et y pose les indicateurs de confiance.
     *
     * La décoration se fait APRÈS la construction, via `getFlatFields()` : les
     * champs vivent dans des Grid, et descendre soi-même dans l'arbre revient à
     * demander leurs enfants à des composants qui n'ont pas encore de conteneur
     * — ce que Filament refuse.
     */
    public static function configure(Schema $schema, AnalysisResult $analysis): Schema
    {
        $schema->components([
            // Le bien est choisi à l'étape du dépôt ; il reste dans l'état car
            // les formulaires réutilisés l'interrogent pour savoir si le bien
            // est assujetti à la TVA.
            Hidden::make('property_id'),
            ...static::fieldsFor($analysis),
        ]);

        foreach ($schema->getFlatFields() as $field) {
            static::annotate($field, $analysis);
        }

        return $schema;
    }

    /**
     * Champs métier, repris tels quels des formulaires de saisie.
     *
     * @return array<int, Component>
     */
    public static function fieldsFor(AnalysisResult $analysis): array
    {
        return match ($analysis->entity()) {
            'furniture' => FurnitureForm::fields(),
            'work' => PropertyWorkForm::fields(),
            'loan' => static::loanFields(),
            // ⚠️ `statement` DOIT avoir sa branche, et son absence était un bug : il
            // tombait dans `default => ExpenseForm::fields()`, dont sept champs sont
            // `required()` et qu'aucune valeur de relevé ne remplit — or `confirm()`
            // appelle `getState()`, qui valide. Confirmer un relevé bancaire depuis
            // l'écran échouait donc sur quatre champs vides, et aucun test ne couvrait
            // ce chemin. Ses lignes vivent dans le tableau Blade, pas dans le schéma.
            'statement' => static::statementFields(),
            'earnings' => static::earningsFields($analysis),
            // ⚠️ `lease` et `income` (quittance) DOIVENT avoir leur branche, pour la
            // même raison que `statement` ci-dessus : sans elle, le cas par défaut
            // casse en silence à la confirmation (piège déjà rencontré, OP 1176).
            'lease' => static::leaseFields(),
            'income' => static::rentReceiptFields(),
            default => ExpenseForm::fields(),
        };
    }

    /**
     * Pastille de confiance + extrait du document en infobulle.
     *
     * Un champ que le modèle n'a pas renseigné n'est pas décoré : l'absence
     * d'indicateur veut dire « à saisir », ce qui est plus lisible qu'une
     * pastille rouge sur un champ vide.
     */
    private static function annotate(Field $field, AnalysisResult $analysis): void
    {
        $name = $field->getName();
        $confidence = $analysis->confidences[$name] ?? null;

        if ($confidence === null) {
            return;
        }

        $field
            ->hint(static::label($confidence))
            ->hintColor(static::color($confidence));

        if (filled($analysis->evidence[$name] ?? null)) {
            $field->hintIcon(
                'heroicon-o-document-magnifying-glass',
                tooltip: 'Lu : « ' . $analysis->evidence[$name] . ' »',
            );
        }
    }

    private static function label(float $confidence): string
    {
        return match (true) {
            $confidence >= self::HIGH => 'Lu avec certitude',
            $confidence >= self::MEDIUM => 'À vérifier',
            default => 'Peu fiable',
        };
    }

    private static function color(float $confidence): string
    {
        return match (true) {
            $confidence >= self::HIGH => 'success',
            $confidence >= self::MEDIUM => 'warning',
            default => 'danger',
        };
    }

    /**
     * En-tête d'un emprunt. Contrairement aux trois autres, LoanForm n'est pas
     * réutilisable : il enchaîne des étapes de wizard et déclenche la génération
     * du tableau théorique — exactement ce qu'un import doit éviter.
     *
     * @return array<int, Component>
     */
    /**
     * En-tête d'un relevé bancaire.
     *
     * Volontairement minimal : tout le contenu d'un relevé vit dans ses LIGNES, qui
     * sont pilotées par la vue et non par ce schéma. Les champs sont en lecture seule —
     * ils rappellent ce qui a été lu, ils ne se corrigent pas.
     *
     * @return array<int, Component>
     */
    private static function statementFields(): array
    {
        return [
            Grid::make(3)->schema([
                TextInput::make('bank_name')->label('Banque')->disabled()->dehydrated(),
                TextInput::make('period_start')->label('Du')->disabled()->dehydrated(),
                TextInput::make('period_end')->label('Au')->disabled()->dehydrated(),
            ]),
        ];
    }

    /**
     * En-tête d'un relevé annuel de plateforme.
     *
     * ⚠️ Champs DÉDIÉS, et pas une extraction d'IncomeForm : celui-ci décrit UNE
     * RÉSERVATION — code, voyageur, dates de séjour — dont un relevé annuel ne porte
     * rien. Ses `income_date` et `amount` n'auraient aucun sens en en-tête, les douze
     * montants vivant dans les lignes. Même raison que loanFields().
     *
     * @return array<int, Component>
     */
    private static function earningsFields(AnalysisResult $analysis): array
    {
        return [
            Grid::make(3)->schema([
                Select::make('source')
                    ->label('Plateforme')
                    ->options(Income::sourceLabels())
                    ->required(),
                // ⚠️ `required()` est un choix, pas un oubli : c'est le SEUL champ dont
                // dépendent les douze dates. Le laisser passer à null créerait des
                // recettes non datables, ou pire, datées d'une année fausse.
                TextInput::make('fiscal_year')
                    ->label('Année du relevé')
                    ->required()
                    ->numeric()
                    ->minValue(2000)
                    ->maxValue((int) date('Y') + 1)
                    ->helperText('Les recettes sont datées du dernier jour de leur mois.'),
                Select::make('tva_rate')
                    ->label('TVA')
                    ->options(TvaRate::options())
                    ->required(),
            ]),
        ];
    }

    private static function loanFields(): array
    {
        return [
            TextInput::make('bank_name')
                ->label('Banque')
                ->required(),
            Grid::make(2)->schema([
                TextInput::make('amount')
                    ->label('Capital emprunté')
                    ->suffix('€')
                    ->required()
                    ->numeric()
                    ->step(0.01)
                    ->formatStateUsing(fn ($state) => $state ? number_format($state / 100, 2, '.', '') : null)
                    ->dehydrateStateUsing(fn ($state) => (int) round(((float) $state) * 100)),
                TextInput::make('annual_rate')
                    ->label('Taux annuel')
                    ->suffix('%')
                    ->required()
                    ->numeric()
                    ->step(0.001),
            ]),
            Grid::make(2)->schema([
                TextInput::make('duration_months')
                    ->label('Durée')
                    ->suffix('mois')
                    ->required()
                    ->numeric(),
                DatePicker::make('start_date')
                    ->label('Date d\'effet')
                    ->required()
                    ->displayFormat('d/m/Y')
                    ->helperText('La première échéance tombe un mois après cette date.'),
            ]),
            Grid::make(2)->schema([
                TextInput::make('monthly_payment')
                    ->label('Mensualité hors assurance')
                    ->suffix('€')
                    ->numeric()
                    ->step(0.01)
                    ->formatStateUsing(fn ($state) => $state ? number_format($state / 100, 2, '.', '') : null)
                    ->dehydrateStateUsing(fn ($state) => (int) round(((float) $state) * 100)),
                TextInput::make('insurance_monthly')
                    ->label('Assurance mensuelle')
                    ->suffix('€')
                    ->numeric()
                    ->step(0.01)
                    ->formatStateUsing(fn ($state) => $state ? number_format($state / 100, 2, '.', '') : null)
                    ->dehydrateStateUsing(fn ($state) => (int) round(((float) $state) * 100)),
            ]),
            Select::make('insurance_type')
                ->label('Type d\'assurance')
                ->options(Loan::insuranceTypeLabels())
                ->default(Loan::INSURANCE_FIXED)
                ->required(),
            // Les frais d'emprunt (dossier, courtage, caution) figurent rarement dans un
            // simple tableau d'amortissement bancaire — en revanche une OFFRE DE PRÊT les
            // imprime en général en toutes lettres, et le Normalizer les reprend alors
            // (OP 2872). Champs laissés à 0/vide par défaut quand le document ne les porte
            // pas, à l'utilisateur de les compléter s'il en a payé.
            Grid::make(2)->schema([
                TextInput::make('fees_amount')
                    ->label('Frais d\'emprunt')
                    ->suffix('€')
                    ->numeric()
                    ->step(0.01)
                    ->default(0)
                    ->formatStateUsing(fn ($state) => $state ? number_format($state / 100, 2, '.', '') : '0')
                    ->dehydrateStateUsing(fn ($state) => (int) round(((float) $state) * 100))
                    ->hintIcon('heroicon-o-question-mark-circle', tooltip: 'Frais de dossier, courtage, part non restituable d\'une caution. Repris automatiquement si l\'offre de prêt les mentionne, sinon à saisir ici.'),
                DatePicker::make('fees_paid_on')
                    ->label('Date de paiement des frais')
                    ->displayFormat('d/m/Y')
                    ->hintIcon('heroicon-o-question-mark-circle', tooltip: 'Laissez vide pour reprendre la date d\'effet de l\'emprunt.'),
            ]),
        ];
    }

    /**
     * En-tête d'un bail (OP 1176). Dédié plutôt que réutilisé de `LeaseForm` : celui-ci
     * répartit ses champs sur deux Sections visuelles propres à l'écran de saisie, et
     * la validation de chevauchement y est câblée au `Get` du formulaire complet — la
     * relecture n'a besoin que des champs, `Lease::assertValid()` reste le dernier
     * rempart à `apply()`, même parti que `loanFields()` ci-dessus pour `LoanForm`.
     *
     * @return array<int, Component>
     */
    private static function leaseFields(): array
    {
        return [
            TextInput::make('tenant_name')
                ->label('Locataire')
                ->required()
                ->maxLength(255),
            Grid::make(2)->schema([
                DatePicker::make('start_date')
                    ->label('Début du bail')
                    ->required()
                    ->displayFormat('d/m/Y'),
                DatePicker::make('end_date')
                    ->label('Fin du bail')
                    ->displayFormat('d/m/Y')
                    ->helperText('Laissez vide tant que le bail court.'),
            ]),
            Grid::make(3)->schema([
                TextInput::make('rent_amount')
                    ->label('Loyer hors charges')
                    ->suffix('€')
                    ->required()
                    ->numeric()
                    ->step(0.01)
                    ->formatStateUsing(fn ($state) => $state ? number_format($state / 100, 2, '.', '') : null)
                    ->dehydrateStateUsing(fn ($state) => (int) round(((float) $state) * 100)),
                TextInput::make('charges_amount')
                    ->label('Charges')
                    ->suffix('€')
                    ->numeric()
                    ->step(0.01)
                    ->default(0)
                    ->formatStateUsing(fn ($state) => $state ? number_format($state / 100, 2, '.', '') : '0')
                    ->dehydrateStateUsing(fn ($state) => (int) round(((float) $state) * 100)),
                Select::make('charges_mode')
                    ->label('Charges')
                    ->options(Lease::chargesModeLabels())
                    ->default(Lease::CHARGES_PROVISIONS)
                    ->required()
                    ->selectablePlaceholder(false),
            ]),
            TextInput::make('due_day')
                ->label('Jour d\'échéance')
                ->required()
                ->integer()
                ->minValue(1)
                ->maxValue(31)
                ->default(1)
                ->helperText('Chaque loyer généré depuis ce bail sera daté de ce jour.'),
        ];
    }

    /**
     * En-tête d'une quittance (OP 1176) : une recette de location à l'année, rattachée
     * au bail actif sur le bien à cette date si `DocumentAnalysisService` en a trouvé
     * un — `lease_id` reste modifiable, pour une quittance sans bail saisi dans l'app.
     *
     * @return array<int, Component>
     */
    private static function rentReceiptFields(): array
    {
        return [
            Select::make('lease_id')
                ->label('Bail')
                ->options(fn (Get $get) => Lease::withoutGlobalScopes()
                    ->where('property_id', $get('property_id'))
                    ->orderByDesc('start_date')
                    ->get()
                    ->mapWithKeys(fn (Lease $lease) => [
                        $lease->id => $lease->tenant_name . ' — depuis le ' . $lease->start_date->format('d/m/Y'),
                    ])
                    ->all())
                ->searchable()
                ->native(false)
                ->helperText('Rattaché automatiquement au bail actif sur ce bien à cette date, s\'il y en a un. Laissez vide pour une recette sans bail.'),
            Grid::make(2)->schema([
                DatePicker::make('income_date')
                    ->label('Date du loyer')
                    ->required()
                    ->displayFormat('d/m/Y'),
                DatePicker::make('paid_date')
                    ->label('Encaissé le')
                    ->displayFormat('d/m/Y'),
            ]),
            Grid::make(2)->schema([
                TextInput::make('amount')
                    ->label('Montant perçu')
                    ->suffix('€')
                    ->required()
                    ->numeric()
                    ->step(0.01)
                    ->formatStateUsing(fn ($state) => $state ? number_format($state / 100, 2, '.', '') : null)
                    ->dehydrateStateUsing(fn ($state) => (int) round(((float) $state) * 100))
                    ->hintIcon('heroicon-o-question-mark-circle', tooltip: 'Loyer et charges, ce que le locataire a versé : c\'est la recette imposable.'),
                TextInput::make('charges_amount')
                    ->label('Dont charges')
                    ->suffix('€')
                    ->numeric()
                    ->step(0.01)
                    ->default(0)
                    ->formatStateUsing(fn ($state) => $state ? number_format($state / 100, 2, '.', '') : '0')
                    ->dehydrateStateUsing(fn ($state) => (int) round(((float) $state) * 100)),
            ]),
            TextInput::make('guest_name')
                ->label('Locataire'),
            Hidden::make('source')
                ->default(Income::SOURCE_LEASE_RENT),
        ];
    }
}
