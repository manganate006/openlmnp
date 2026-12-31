<?php

namespace App\Filament\Pages;

use App\Models\Property;
use App\Services\DepreciationService;
use App\Services\LoanService;
use App\Support\DocumentStorage;
use App\Support\DossierContext;
use App\Support\MicroBicRules;
use BackedEnum;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Wizard;
use Filament\Schemas\Components\Wizard\Step;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\HtmlString;
use UnitEnum;

class OnboardingWizard extends Page implements HasForms
{
    use InteractsWithForms;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRocketLaunch;
    protected static string|UnitEnum|null $navigationGroup = 'Configuration';
    protected static ?string $navigationLabel = 'Premier lancement';
    protected static ?string $title = 'Assistant de configuration';
    protected static ?int $navigationSort = 1;
    protected string $view = 'filament.pages.onboarding-wizard';

    /**
     * Un compte « membre » n'a jamais de biens à lui : cet assistant n'en crée que
     * dans le principal (lot « dossiers membre », décision du 2026-10-15).
     */
    public static function canAccess(): bool
    {
        return parent::canAccess() && ! DossierContext::isMemberActingAsPrincipal();
    }

    public ?array $data = [];

    public static function shouldRegisterNavigation(): bool
    {
        return Property::count() === 0;
    }

    public function mount(): void
    {
        if (Property::count() > 0) {
            $this->redirect('/');
            return;
        }

        // Événement navigateur relayé vers le dataLayer GTM (partials/gtm-head)
        $this->dispatch('analytics', ['event' => 'tutorial_begin']);

        $this->form->fill([
            'type' => 'apartment',
            'rental_type' => 'seasonal',
            'residence_situation' => Property::RESIDENCE_SEPARATE,
            'tourism_classification' => Property::CLASSIFICATION_UNCLASSIFIED,
            'land_percentage' => 15,
            'insurance_type' => 'fixed',
            // fill() avec un argument n'applique PAS les ->default() des champs :
            // sans cette ligne le toggle s'affiche désactivé et aucun composant
            // d'amortissement n'est généré.
            'generate_default_components' => true,
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Wizard::make([
                    $this->stepWelcome(),
                    $this->stepProperty(),
                    $this->stepSurfaces(),
                    $this->stepAcquisition(),
                    $this->stepRental(),
                    $this->stepLoan(),
                    $this->stepDepreciation(),
                    $this->stepSummary(),
                ])
                ->columnSpanFull()
                ->submitAction(new HtmlString(
                    '<button type="submit"
                        class="fi-btn fi-btn-size-md fi-btn-color-primary fi-color-custom relative grid-flow-col items-center justify-center font-semibold outline-none transition duration-75 focus-visible:ring-2 rounded-lg gap-1.5 px-4 py-2 text-sm inline-grid shadow-sm bg-custom-600 text-white hover:bg-custom-500 dark:bg-custom-500 dark:hover:bg-custom-400"
                        style="--c-400:var(--primary-400);--c-500:var(--primary-500);--c-600:var(--primary-600);"
                    >
                        Terminer la configuration
                    </button>'
                )),
            ]);
    }

    /**
     * Suivi de la progression dans le wizard : l'événement onboarding_step part
     * quand l'étape est validée (clic « Suivant »), relayé vers le dataLayer GTM.
     */
    private function trackStep(int $step, string $stepName): \Closure
    {
        return fn () => $this->dispatch('analytics', [
            'event' => 'onboarding_step',
            'step' => $step,
            'step_name' => $stepName,
        ]);
    }

    // -------------------------------------------------------------------------
    // Étape 1 : Bienvenue
    // -------------------------------------------------------------------------

    private function stepWelcome(): Step
    {
        return Step::make('Bienvenue')
            ->afterValidation($this->trackStep(1, 'welcome'))
            ->icon('heroicon-o-sparkles')
            ->description('Présentation de l\'assistant')
            ->schema([
                Placeholder::make('welcome_text')
                    ->label('Présentation de l\'assistant')
                    ->hiddenLabel()
                    ->content(new HtmlString(
                        '<div class="rounded-xl border border-primary-200 bg-primary-50 p-6 dark:border-primary-700 dark:bg-primary-900/20">'
                        . '<h2 class="text-xl font-bold text-primary-700 dark:text-primary-300 mb-3">Bienvenue sur OpenLMNP !</h2>'
                        . '<p class="text-sm text-gray-700 dark:text-gray-300 mb-4">'
                        . 'Cet assistant va vous guider pour configurer votre comptabilité LMNP en quelques étapes :'
                        . '</p>'
                        . '<ol class="list-decimal list-inside space-y-2 text-sm text-gray-600 dark:text-gray-400">'
                        . '<li><strong>Votre bien immobilier</strong> — nom, adresse, type</li>'
                        . '<li><strong>Les surfaces</strong> — pour calculer la quote-part</li>'
                        . '<li><strong>L\'acquisition</strong> — prix, frais de notaire, valeur vénale</li>'
                        . '<li><strong>La location</strong> — date de début, liens d\'annonces</li>'
                        . '<li><strong>L\'emprunt</strong> — conditions et assurance (optionnel)</li>'
                        . '<li><strong>Les amortissements</strong> — composants par défaut</li>'
                        . '</ol>'
                        . '<p class="text-xs text-gray-500 dark:text-gray-500 mt-4">Vous pourrez modifier toutes ces informations plus tard.</p>'
                        . '</div>'
                    )),

                // Deux portes, pas une. Quelqu'un qui arrive d'un cabinet ne doit pas
                // dérouler l'assistant de premier lancement puis découvrir, une fois son
                // bien créé, que ses amortissements passés ont disparu : la reprise se
                // propose ICI, au premier écran, sinon personne ne la trouve.
                // `->label('')` n'efface pas le libellé dans Filament 5 : il affiche le nom
                // du champ (« Start choice »). `hiddenLabel()` est le seul qui le retire.
                Placeholder::make('start_choice')
                    ->label('Point de départ')
                    ->hiddenLabel()
                    ->content(new HtmlString(
                        '<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(260px,100%),1fr));gap:12px;margin-top:16px;">'
                        . '<div style="padding:13px 14px;border-radius:12px;background:var(--olmnp-success-bg);border:1px solid var(--olmnp-success-solid);">'
                        . '<b style="display:block;font-size:13.5px;color:var(--olmnp-success-fg);margin-bottom:3px;">Je démarre une nouvelle location</b>'
                        . '<span style="font-size:12.5px;color:var(--olmnp-success-fg);">Vous n\'avez encore rien déclaré au réel pour ce bien. '
                        . 'On part de zéro, l\'assistant vous guide — continuez simplement ci-dessous.</span>'
                        . '</div>'
                        . '<a href="' . RepriseDossier::getUrl() . '" '
                        . 'style="display:block;padding:13px 14px;border-radius:12px;background:var(--olmnp-surface);'
                        . 'border:1px solid var(--olmnp-border-strong);text-decoration:none;">'
                        . '<b style="display:block;font-size:13.5px;color:var(--olmnp-fg-strong);margin-bottom:3px;">J\'ai déjà une comptabilité LMNP</b>'
                        . '<span style="font-size:12.5px;color:var(--olmnp-fg-muted);">Vous avez une liasse 2033 d\'un expert-comptable ou d\'un autre '
                        . 'logiciel. On reprend vos amortissements et vos reports en 5 étapes, sans ressaisir le passé.</span>'
                        . '</a>'
                        . '</div>'
                    )),
            ]);
    }

    // -------------------------------------------------------------------------
    // Étape 2 : Informations du bien
    // -------------------------------------------------------------------------

    private function stepProperty(): Step
    {
        return Step::make('Votre bien')
            ->afterValidation($this->trackStep(2, 'property'))
            ->icon('heroicon-o-home-modern')
            ->description('Informations générales')
            ->schema([
                DocumentStorage::protect(FileUpload::make('photo_path')
                    ->label('Photo du bien')
                    ->image()
                    ->directory(DocumentStorage::directory('photos-biens'))
                    ->getUploadedFileNameForStorageUsing(
                        DocumentStorage::filename('acquisition_date', 'name')
                    )
                    ->automaticallyResizeImagesMode('cover')
                    ->automaticallyResizeImagesToWidth('1280')
                    ->automaticallyResizeImagesToHeight('1280')
                    ->maxSize(10240)
                    ->imagePreviewHeight('250')
                    ->panelLayout('integrated')
                    ->openable()
                    ->preventFilePathTampering(allowFilePathUsing: DocumentStorage::belongsToCurrentUser())
                    ->columnSpanFull()),
                TextInput::make('name')
                    ->label('Nom du bien')
                    ->placeholder('Ex : La Bastide, Studio Paris 11...')
                    ->required()
                    ->maxLength(255),
                Grid::make(2)->schema([
                    Select::make('type')
                        ->label('Type de bien')
                        ->options(Property::typeLabels())
                        ->required()
                        ->default('apartment'),
                    Select::make('rental_type')
                        ->label('Type de location')
                        ->options(Property::rentalTypeLabels())
                        ->required()
                        ->default('seasonal')
                        ->live()
                        ->afterStateUpdated(fn (callable $set, $state) => $set(
                            'tourism_classification',
                            MicroBicRules::defaultClassificationForRentalType($state)
                        )),
                ]),
                // Mêmes attributs que la fiche d'un bien : un seul composant sert les deux.
                Grid::make(3)->schema([
                    TextInput::make('address')
                        ->label('Adresse')
                        ->required()
                        ->extraInputAttributes(['data-address-group' => 'property', 'data-address-role' => 'address'])
                        ->helperText('Commencez à taper : les adresses de la Base Adresse Nationale vous sont proposées.'),
                    TextInput::make('city')
                        ->label('Ville')
                        ->required()
                        ->extraInputAttributes(['data-address-group' => 'property', 'data-address-role' => 'city']),
                    TextInput::make('postal_code')
                        ->label('Code postal')
                        ->required()
                        ->maxLength(10)
                        ->extraInputAttributes(['data-address-group' => 'property', 'data-address-role' => 'postal_code']),
                ]),
            ]);
    }

    // -------------------------------------------------------------------------
    // Étape 3 : Surfaces
    // -------------------------------------------------------------------------

    private function stepSurfaces(): Step
    {
        return Step::make('Surfaces')
            ->afterValidation($this->trackStep(3, 'surfaces'))
            ->icon('heroicon-o-square-3-stack-3d')
            ->description('Quote-part du bien loué')
            ->schema([
                Select::make('residence_situation')
                    ->label('Situation du logement')
                    ->options(Property::residenceSituationLabels())
                    ->required()
                    ->default(Property::RESIDENCE_SEPARATE)
                    ->live()
                    ->helperText(function (callable $get) {
                        return match ($get('residence_situation')) {
                            Property::RESIDENCE_INDEPENDENT_UNIT => 'Meublé distinct de votre résidence principale pour la loi : pas de limite de 120 jours, pas d\'art. 35 bis, CFE due en principe, THRS si usage familial. Surface totale = toute la propriété ; prix/valeur = ceux de la propriété entière.',
                            Property::RESIDENCE_PART_OF_RESIDENCE => 'La quote-part (surface louée ÷ totale) s\'applique aux charges communes et à l\'amortissement.',
                            default => 'Quote-part = 100 % si vous ne déclarez que la partie louée.',
                        };
                    }),
                Grid::make(2)->schema([
                    TextInput::make('total_area')
                        ->label('Surface totale')
                        ->suffix('m²')
                        ->required()
                        ->numeric()
                        ->minValue(1)
                        ->live(onBlur: true),
                    TextInput::make('rented_area')
                        ->label('Surface louée')
                        ->suffix('m²')
                        ->required()
                        ->numeric()
                        ->minValue(1)
                        ->live(onBlur: true),
                ]),
                // ⚠️ PAS un champ du bien : une alternative à `rented_area` pour qui connaît
                // sa quote-part sans connaître le nombre exact de m² loués — mêmes règles
                // que `PropertyForm::surfaceFields()`, à ne pas faire diverger.
                TextInput::make('quota_share_percent')
                    ->label('Quote-part louée (alternative à la surface louée)')
                    ->suffix('%')
                    ->numeric()
                    ->step(0.1)
                    ->minValue(0)
                    ->maxValue(100)
                    ->dehydrated(false)
                    ->live(onBlur: true)
                    ->afterStateUpdated(function (callable $get, callable $set) {
                        $total = (float) ($get('total_area') ?? 0);
                        $percent = (float) ($get('quota_share_percent') ?? 0);

                        if ($total <= 0) {
                            return;
                        }

                        $set('rented_area', (string) max(1, (int) round($total * $percent / 100)));
                    })
                    ->helperText('Saisissez SOIT la surface louée ci-dessus, SOIT cette quote-part.'),
                Placeholder::make('quota_preview')
                    ->label('Quote-part calculée')
                    ->content(function (callable $get) {
                        $total = (float) ($get('total_area') ?? 0);
                        $rented = (float) ($get('rented_area') ?? 0);
                        if ($total <= 0) return 'Saisissez les surfaces pour voir la quote-part';
                        $quota = round($rented / $total * 100, 1);
                        return new HtmlString(
                            '<span class="text-lg font-bold text-primary-600">' . $quota . ' %</span>'
                            . '<span class="ml-2 text-sm text-gray-500">(' . $rented . ' m² / ' . $total . ' m²)</span>'
                        );
                    }),
            ]);
    }

    // -------------------------------------------------------------------------
    // Étape 4 : Acquisition
    // -------------------------------------------------------------------------

    private function stepAcquisition(): Step
    {
        return Step::make('Acquisition')
            ->afterValidation($this->trackStep(4, 'acquisition'))
            ->icon('heroicon-o-banknotes')
            ->description('Prix et valeur du bien')
            ->schema([
                Grid::make(3)->schema([
                    TextInput::make('acquisition_price')
                        ->label('Prix d\'achat')
                        ->suffix('€')
                        ->required()
                        ->numeric()
                        ->step(1)
                        ->formatStateUsing(fn ($state) => $state ? number_format($state / 100, 0, '.', '') : null)
                        ->dehydrateStateUsing(fn ($state) => (int) round(((float) $state) * 100)),
                    TextInput::make('notary_fees')
                        ->label('Frais de notaire')
                        ->suffix('€')
                        ->numeric()
                        ->step(1)
                        ->default(0)
                        ->formatStateUsing(fn ($state) => $state ? number_format($state / 100, 0, '.', '') : '0')
                        ->dehydrateStateUsing(fn ($state) => (int) round(((float) $state) * 100))
                        ->hintIcon('heroicon-o-question-mark-circle', tooltip: 'Amortis sur 25 ans, avec quote-part surface'),
                    TextInput::make('agency_fees')
                        ->label('Honoraires agence')
                        ->suffix('€')
                        ->numeric()
                        ->step(1)
                        ->default(0)
                        ->formatStateUsing(fn ($state) => $state ? number_format($state / 100, 0, '.', '') : '0')
                        ->dehydrateStateUsing(fn ($state) => (int) round(((float) $state) * 100))
                        ->hintIcon('heroicon-o-question-mark-circle', tooltip: 'Amortis sur 25 ans, avec quote-part surface'),
                    DatePicker::make('acquisition_date')
                        ->label('Date d\'achat')
                        ->required()
                        ->displayFormat('d/m/Y'),
                ]),
                Grid::make(3)->schema([
                    TextInput::make('market_value')
                        ->label('Valeur vénale')
                        ->suffix('€')
                        ->numeric()
                        ->step(1)
                        ->formatStateUsing(fn ($state) => $state ? number_format($state / 100, 0, '.', '') : null)
                        ->dehydrateStateUsing(fn ($state) => $state ? (int) round(((float) $state) * 100) : null)
                        ->hintIcon('heroicon-o-question-mark-circle', tooltip: 'Si bien possédé avant la location'),
                    DatePicker::make('market_value_date')
                        ->label('Date estimation')
                        ->displayFormat('d/m/Y'),
                    TextInput::make('land_percentage')
                        ->label('Terrain non amortissable')
                        ->suffix('%')
                        ->required()
                        ->numeric()
                        ->default(15)
                        ->minValue(0)
                        ->maxValue(50),
                ]),
            ]);
    }

    // -------------------------------------------------------------------------
    // Étape 5 : Location
    // -------------------------------------------------------------------------

    private function stepRental(): Step
    {
        return Step::make('Location')
            ->afterValidation($this->trackStep(5, 'rental'))
            ->icon('heroicon-o-calendar')
            ->description('Début de location et annonces')
            ->schema([
                DatePicker::make('rental_start_date')
                    ->label('Date de début de location')
                    ->required()
                    ->displayFormat('d/m/Y')
                    ->hintIcon('heroicon-o-question-mark-circle', tooltip: 'Date de démarrage du LMNP au régime réel. Sert de point de départ pour le calcul des amortissements. Si vous avez loué ce bien au micro-BIC avant, indiquez ici le début du réel et renseignez la première mise en location dans la fiche du bien.')
                    ->hint('Les amortissements démarrent à cette date.'),
                Select::make('tourism_classification')
                    ->label('Classement micro-BIC')
                    ->options(Property::tourismClassificationLabels())
                    ->required()
                    ->default(Property::CLASSIFICATION_UNCLASSIFIED)
                    ->helperText('Pré-rempli d\'après le type de location, modifiable. Détermine l\'abattement et le plafond du micro-BIC — sans effet sur le régime réel.'),
                Repeater::make('listing_urls')
                    ->label('Liens d\'annonces')
                    ->schema([
                        TextInput::make('label')
                            ->label('Plateforme')
                            ->placeholder('Airbnb, Booking...')
                            ->required(),
                        TextInput::make('url')
                            ->label('URL')
                            ->url()
                            ->placeholder('https://...')
                            ->required(),
                    ])
                    ->columns(2)
                    ->addActionLabel('Ajouter un lien')
                    ->defaultItems(0),
                Textarea::make('notes')
                    ->label('Notes')
                    ->rows(3),
            ]);
    }

    // -------------------------------------------------------------------------
    // Étape 6 : Emprunt (optionnel)
    // -------------------------------------------------------------------------

    private function stepLoan(): Step
    {
        return Step::make('Emprunt')
            ->afterValidation($this->trackStep(6, 'loan'))
            ->icon('heroicon-o-credit-card')
            ->description('Optionnel — conditions de votre prêt')
            ->schema([
                Toggle::make('has_loan')
                    ->label('J\'ai un emprunt pour ce bien')
                    ->default(false)
                    ->live(),

                Section::make('Conditions de l\'emprunt')
                    ->visible(fn (callable $get) => (bool) $get('has_loan'))
                    ->schema([
                        TextInput::make('loan_bank_name')
                            ->label('Banque')
                            ->placeholder('Ex : BNP, Crédit Agricole...'),
                        Grid::make(2)->schema([
                            TextInput::make('loan_amount')
                                ->label('Montant emprunté')
                                ->suffix('€')
                                ->numeric()
                                ->step(1),
                            TextInput::make('loan_annual_rate')
                                ->label('Taux annuel')
                                ->suffix('%')
                                ->numeric()
                                ->step(0.001),
                        ]),
                        Grid::make(2)->schema([
                            TextInput::make('loan_duration_months')
                                ->label('Durée')
                                ->suffix('mois')
                                ->numeric(),
                            DatePicker::make('loan_start_date')
                                ->label('Date de début')
                                ->displayFormat('d/m/Y'),
                        ]),
                        TextInput::make('loan_monthly_payment')
                            ->label('Mensualité (hors assurance)')
                            ->suffix('€')
                            ->numeric()
                            ->step(0.01)
                            ->default(0)
                            ->hint('0 = calcul automatique'),
                        Toggle::make('loan_is_dedicated')
                            ->label('Emprunt dédié à ce logement')
                            ->helperText('Cochez s\'il finance exclusivement le logement loué (déduit à 100 %, sans quote-part).')
                            ->default(false),
                        Grid::make(2)->schema([
                            TextInput::make('loan_fees_amount')
                                ->label('Frais d\'emprunt')
                                ->suffix('€')
                                ->numeric()
                                ->step(0.01)
                                ->default(0)
                                ->hint('Frais de dossier, courtage, part non restituable d\'une caution.'),
                            DatePicker::make('loan_fees_paid_on')
                                ->label('Date de paiement des frais')
                                ->displayFormat('d/m/Y')
                                ->hint('Vide = date de début de l\'emprunt'),
                        ]),
                    ]),

                Section::make('Assurance emprunteur')
                    ->visible(fn (callable $get) => (bool) $get('has_loan'))
                    ->schema([
                        Select::make('insurance_type')
                            ->label('Type d\'assurance')
                            ->options(\App\Models\Loan::insuranceTypeLabels())
                            ->default('fixed')
                            ->live(),
                        TextInput::make('loan_insurance_monthly')
                            ->label('Montant mensuel')
                            ->suffix('€/mois')
                            ->numeric()
                            ->step(0.01)
                            ->default(0)
                            ->visible(fn (callable $get) => ($get('insurance_type') ?? 'fixed') === 'fixed'),
                        TextInput::make('loan_insurance_rate')
                            ->label('Taux annuel assurance')
                            ->suffix('%')
                            ->numeric()
                            ->step(0.001)
                            ->default(0)
                            ->visible(fn (callable $get) => ($get('insurance_type') ?? 'fixed') === 'variable'),
                    ]),
            ]);
    }

    // -------------------------------------------------------------------------
    // Étape 7 : Amortissements
    // -------------------------------------------------------------------------

    private function stepDepreciation(): Step
    {
        return Step::make('Amortissements')
            ->afterValidation($this->trackStep(7, 'depreciation'))
            ->icon('heroicon-o-building-library')
            ->description('Composants par défaut générés automatiquement')
            ->schema([
                Toggle::make('generate_default_components')
                    ->label('Générer les 6 composants d\'amortissement par défaut')
                    ->helperText('Gros œuvre (50 ans), Toiture (25 ans), Installations électriques (25 ans), Étanchéité (15 ans), Agencements intérieurs (15 ans), Plomberie / sanitaire (15 ans)')
                    ->default(true),
                Placeholder::make('depreciation_info')
                    ->label('')
                    ->content(new HtmlString(
                        '<div class="rounded-lg border border-blue-200 bg-blue-50 p-4 text-sm dark:border-blue-700 dark:bg-blue-900/20">'
                        . '<p class="font-medium text-blue-800 dark:text-blue-300 mb-2">Comment fonctionne l\'amortissement ?</p>'
                        . '<ul class="list-disc list-inside space-y-1 text-blue-700 dark:text-blue-400">'
                        . '<li>Le bien est décomposé en composants (gros oeuvre, toiture, etc.)</li>'
                        . '<li>Chaque composant est amorti sur sa durée propre</li>'
                        . '<li>Le terrain (non amortissable) est exclu de la base</li>'
                        . '<li>L\'amortissement est plafonné : il ne peut pas créer de déficit</li>'
                        . '<li>L\'excédent des exercices clos jusqu\'en 2026 est reporté, au plus tard jusqu\'en 2036. À partir de 2027, il est perdu</li>'
                        . '</ul>'
                        . '<p class="mt-3 text-xs text-blue-600 dark:text-blue-500">Vous pourrez ajouter des travaux et du mobilier plus tard.</p>'
                        . '</div>'
                    )),
            ]);
    }

    // -------------------------------------------------------------------------
    // Étape 8 : Récapitulatif
    // -------------------------------------------------------------------------

    private function stepSummary(): Step
    {
        return Step::make('Récapitulatif')
            ->icon('heroicon-o-check-circle')
            ->description('Vérifiez avant de valider')
            ->schema([
                Placeholder::make('summary')
                    ->label('')
                    ->content(function (callable $get) {
                        $lines = [
                            ['Bien', $get('name') ?: '—'],
                            ['Type', Property::typeLabels()[$get('type')] ?? '—'],
                            ['Adresse', implode(', ', array_filter([$get('address'), $get('postal_code'), $get('city')]))],
                            ['Situation', Property::residenceSituationLabels()[$get('residence_situation')] ?? '—'],
                            ['Surfaces', ($get('rented_area') ?? '?') . ' m² / ' . ($get('total_area') ?? '?') . ' m²'],
                        ];

                        $price = $get('acquisition_price');
                        if ($price) {
                            $lines[] = ['Prix d\'achat', number_format((float) $price, 0, ',', ' ') . ' €'];
                        }

                        if ($get('has_loan')) {
                            $loanAmount = $get('loan_amount');
                            $lines[] = ['Emprunt', $loanAmount ? number_format((float) $loanAmount, 0, ',', ' ') . ' €' : 'Oui'];
                        }

                        $rows = implode('', array_map(function ($line) {
                            return '<tr class="border-b border-gray-100 dark:border-gray-700">'
                                // e() : la valeur vient de la saisie (nom, adresse…).
                                . '<td class="py-2 pr-4 text-sm font-medium text-gray-600 dark:text-gray-400">' . e($line[0]) . '</td>'
                                . '<td class="py-2 text-sm text-gray-900 dark:text-white">' . e($line[1]) . '</td>'
                                . '</tr>';
                        }, $lines));

                        return new HtmlString(
                            '<div class="rounded-lg border border-gray-200 dark:border-gray-700 overflow-hidden">'
                            . '<table class="w-full"><tbody>' . $rows . '</tbody></table>'
                            . '</div>'
                        );
                    }),
            ]);
    }

    // -------------------------------------------------------------------------
    // Soumission
    // -------------------------------------------------------------------------

    public function create(): void
    {
        // getState() valide et déshydrate le formulaire (FileUpload notamment :
        // l'état brut est un tableau, la déshydratation le convertit en chemin).
        $data = $this->form->getState();

        // 1. Créer le bien
        $property = Property::create([
            'user_id' => auth()->id(),
            'name' => $data['name'],
            'type' => $data['type'],
            'rental_type' => $data['rental_type'],
            'address' => $data['address'],
            'city' => $data['city'],
            'postal_code' => $data['postal_code'],
            'total_area' => (int) $data['total_area'],
            'rented_area' => (int) $data['rented_area'],
            'residence_situation' => $data['residence_situation'] ?? Property::RESIDENCE_SEPARATE,
            'tourism_classification' => $data['tourism_classification'] ?? Property::CLASSIFICATION_UNCLASSIFIED,
            // Déjà en centimes : dehydrateStateUsing() a converti les euros saisis
            // lors du getState() ci-dessus. Ne pas multiplier une seconde fois.
            'acquisition_price' => (int) ($data['acquisition_price'] ?? 0),
            'notary_fees' => (int) ($data['notary_fees'] ?? 0),
            'agency_fees' => (int) ($data['agency_fees'] ?? 0),
            'acquisition_date' => $data['acquisition_date'],
            'market_value' => $data['market_value'] ?? null,
            'market_value_date' => $data['market_value_date'] ?? null,
            'land_percentage' => (int) ($data['land_percentage'] ?? 15),
            'rental_start_date' => $data['rental_start_date'],
            'listing_urls' => $data['listing_urls'] ?? [],
            'notes' => $data['notes'] ?? null,
            'photo_path' => $data['photo_path'] ?? null,
        ]);

        // 2. Générer les composants d'amortissement
        if ($data['generate_default_components'] ?? true) {
            app(DepreciationService::class)->generateDefaultComponents($property);
        }

        // 3. Créer l'emprunt si renseigné
        if (!empty($data['has_loan']) && !empty($data['loan_amount'])) {
            $loan = $property->loans()->create([
                'bank_name' => $data['loan_bank_name'] ?? null,
                'amount' => (int) round(((float) $data['loan_amount']) * 100),
                'annual_rate' => (float) ($data['loan_annual_rate'] ?? 0),
                'duration_months' => (int) ($data['loan_duration_months'] ?? 240),
                'start_date' => $data['loan_start_date'] ?? $data['acquisition_date'],
                'monthly_payment' => (int) round(((float) ($data['loan_monthly_payment'] ?? 0)) * 100),
                'insurance_type' => $data['insurance_type'] ?? 'fixed',
                'insurance_monthly' => (int) round(((float) ($data['loan_insurance_monthly'] ?? 0)) * 100),
                'insurance_rate' => (float) ($data['loan_insurance_rate'] ?? 0),
                'is_dedicated' => (bool) ($data['loan_is_dedicated'] ?? false),
                'fees_amount' => (int) round(((float) ($data['loan_fees_amount'] ?? 0)) * 100),
                'fees_paid_on' => $data['loan_fees_paid_on'] ?? null,
            ]);

            app(LoanService::class)->generateSchedule($loan);
        }

        // Via la session (flash) : la soumission est suivie d'une redirection,
        // un événement navigateur Livewire serait perdu.
        \App\Providers\AppServiceProvider::queueAnalyticsEvent(['event' => 'property_added', 'source' => 'wizard']);
        \App\Providers\AppServiceProvider::queueAnalyticsEvent(['event' => 'tutorial_complete']);

        Notification::make()
            ->title('Configuration terminée !')
            ->body('Votre bien "' . $property->name . '" a été créé avec succès.')
            ->success()
            ->send();

        $this->redirect('/');
    }
}
