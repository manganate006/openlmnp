<?php

namespace App\Services\Csv;

use App\Models\AccountingEntry;
use App\Models\Document;
use App\Models\Expense;
use App\Models\FiscalYear;
use App\Models\Furniture;
use App\Models\Income;
use App\Models\Lease;
use App\Models\Loan;
use App\Models\LoanInsurancePeriod;
use App\Models\LoanPayment;
use App\Services\FiscalYearService;
use App\Services\LoanService;
use App\Support\DocumentOwners;
use Illuminate\Support\Facades\Storage;
use Illuminate\Database\Eloquent\Model;
use App\Models\Property;
use App\Models\PropertyComponent;
use App\Models\PropertyWork;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Sérialisation et relecture d'un dossier complet (un utilisateur, tous ses biens).
 *
 * Sert deux besoins qui n'en font qu'un : migrer d'une instance auto-hébergée vers le
 * cloud (ou l'inverse), et pouvoir partir. Sur un logiciel AGPL, la réversibilité n'est
 * pas un argument commercial, c'est une promesse — encore faut-il qu'elle soit outillée.
 *
 * ⚠️ **`SCHEMA_VERSION` est un contrat.** Un fichier produit par une version future n'est
 * pas relu « au mieux » : il est refusé. Importer à moitié une comptabilité, c'est la
 * corrompre sans que rien ne le signale, et l'utilisateur ne s'en apercevra qu'à la
 * déclaration.
 *
 * ⚠️ Ce que l'archive NE contient PAS, et pourquoi :
 *   - le **tableau d'amortissement d'un emprunt CALCULÉ** : dérivé lui aussi, il est
 *     RÉGÉNÉRÉ à l'import. Jusqu'au format 2, il ne l'était pas : un dossier importé
 *     n'avait plus aucune échéance, donc plus d'intérêts (294) ni d'assurance (242), et la
 *     liasse surévaluait le résultat sans rien signaler (constaté en rejouant un dossier
 *     réel le 2026-10-29). Un tableau IMPORTÉ de la banque, lui, n'est pas recalculable :
 *     ses échéances voyagent dans l'archive.
 *   - le **mot de passe**, les jetons, les badges et les accès des autres indivisaires : une
 *     archive n'est pas une sauvegarde de compte.
 *
 * Les **exercices** voyagent TELS QUELS depuis le format 11, clôturés compris, avec leurs
 * écritures : ils portent ce qui a été déclaré, et le FEC d'un exercice clôturé se lit dans
 * ses écritures sans jamais les régénérer. Rien n'est recalculé à l'import : `differences()`
 * compare un recalcul fait ici à celui fait à l'export, et ne fait que signaler.
 */
class DossierArchive
{
    /**
     * Version du format.
     *
     * 1 — format initial (2026-09-04) : biens, composants, travaux, mobilier, recettes,
     *     charges, emprunts. Toute évolution non rétrocompatible incrémente ce nombre.
     * 2 — 2026-10-29 : origine du tableau d'amortissement (`schedule_source`) et, pour un
     *     tableau importé de la banque, ses échéances (`payments`). Une version qui ne lit
     *     que le format 1 les ignorerait en silence : d'où le changement de numéro.
     * 3 — 2026-10-30 : première mise en location du bien (`activity_start_date`), distincte
     *     du début du réel. Une version qui l'ignorerait perdrait les amortissements réputés
     *     pratiqués des années au micro-BIC : le cumul (030) changerait sans rien signaler.
     *     Même format : l'année couverte par un cumul repris (`opening_accumulated_year`), qui
     *     manquait — sans elle, l'import recomptait les années déjà dans le cumul.
     * 4 — 2026-11-16 : frais d'emprunt (`fees_amount`, `fees_paid_on`). Une version qui ne
     *     lirait que le format 3 les ignorerait en silence : l'emprunt importé perdrait ses
     *     frais, déduits ou étalés nulle part après coup — la même classe de perte muette
     *     que le format 2 pour les échéances importées.
     * 5 — 2026-11-19 : méthode d'étalement par emprunt (`fees_spread_method`) et remboursement
     *     anticipé (`early_repayment_date`, `early_repayment_amount`). Une version qui ne lit
     *     que le format 4 retombe sur le défaut `linear` et aucun remboursement anticipé : un
     *     emprunt qui avait choisi le prorata des intérêts, ou subi un remboursement
     *     anticipé, perdrait ces deux faits sans que rien ne le signale.
     * 6 - 2026-11-20 : les baux (`leases`), et sur chaque recette la part de charges
     *     qu'elle comprend (`charges_amount`), sa date d'encaissement (`paid_date`) et le
     *     bail qui l'a générée (`lease_index`). Une version qui ne lit que le format 5
     *     perdrait les baux en silence, et leurs loyers ne s'y rattacheraient plus.
     * 7 - 2026-12-01 : bien occupé à titre privé avant la location
     *     (`private_use_before_rental`, issue #27). Une version qui ne lit que le format 6
     *     l'ignorerait, et les intérêts de la période privée redeviendraient déductibles.
     * 8 - 2026-12-12 : date de la 1re échéance d'un emprunt (`first_payment_date`, issue
     *     #31). Une version qui ne lit que le format 7 l'ignorerait, et le tableau recalculé
     *     perdrait les intérêts de la 1re période brisée.
     * 11 - 2027-01-01 : le dossier entier. Exercices et écritures, identité du dossier (SIREN,
     *     indivision et quotes-parts, étalement des frais d'emprunt), justificatifs et photo
     *     rattachés, changements d'assurance de prêt, catégorie des travaux et du mobilier,
     *     nature des recettes, DPE, code INSEE et annonces. 9 et 10 sont réservés à des formats
     *     de la version 3 : ne pas les employer ici.
     */
    public const SCHEMA_VERSION = 11;

    /** Identité du dossier, portée par le compte. Jamais un secret ni un droit. */
    public const PROFILE_COLUMNS = ['siren', 'is_indivision', 'co_owners', 'loan_fees_spread_from'];

    /** `pdf_path` et `fec_path` ne sont plus lus : ils désignaient un fichier de l'installation. */
    public const FISCAL_YEAR_COLUMNS = [
        'year', 'status', 'total_income', 'total_expenses', 'total_depreciation',
        'capped_depreciation', 'deferred_depreciation', 'previous_deferred',
        'opening_deferred_depreciation', 'opening_deficits', 'opening_accumulated_depreciation',
        'opening_source', 'opening_declared_gross_assets', 'opening_declared_result',
        'previous_deficit', 'deficit_imputed', 'deficit_carryforward', 'deficit_detail',
        'fiscal_result', 'social_contributions_override', 'total_tva_collected',
        'total_tva_deductible', 'tva_balance', 'form_data', 'tax_return_generated_at',
        'fec_generated_at', 'transmitted_at', 'ack_number',
    ];

    public const ENTRY_COLUMNS = [
        'entry_date', 'account_code', 'label', 'debit', 'credit', 'piece_ref', 'journal',
    ];

    public const INSURANCE_COLUMNS = [
        'effective_date', 'insurance_type', 'insurance_monthly', 'insurance_rate',
    ];

    public const DOCUMENT_COLUMNS = ['label', 'amount', 'document_date', 'sort_order'];

    /** Porteur d'un justificatif (clés de `DocumentOwners`) => sa liste dans l'archive. */
    public const DOCUMENT_LISTS = [
        'expense' => 'expenses', 'furniture' => 'furniture', 'work' => 'works',
        'income' => 'incomes', 'lease' => 'leases',
    ];

    /** Colonnes d'une échéance, pour un tableau importé (un tableau calculé se régénère). */
    public const PAYMENT_COLUMNS = [
        'payment_date', 'month_number', 'capital_amount', 'interest_amount',
        'insurance_amount', 'remaining_capital',
    ];

    /**
     * Colonnes exportées par table.
     *
     * Liste EXPLICITE, jamais `$model->toArray()` : une colonne technique ajoutée demain
     * entrerait sinon dans l'archive sans que personne l'ait décidé, et l'aller-retour
     * cesserait d'être identique au premier ajout de colonne.
     */
    public const COLUMNS = [
        'properties' => [
            'name', 'address', 'city', 'postal_code', 'type', 'total_area', 'rented_area',
            'acquisition_date', 'acquisition_price', 'notary_fees', 'agency_fees',
            'acquisition_fees_treatment', 'acquisition_fees_duration',
            'market_value', 'market_value_date', 'land_percentage', 'rental_start_date',
            'activity_start_date', 'private_use_before_rental', 'airbnb_commission_rate', 'rental_type', 'tva_regime', 'is_primary_residence',
            'residence_situation', 'tourism_classification', 'notes', 'insee_code', 'dpe_number',
            'dpe_class', 'dpe_established_at', 'dpe_valid_until', 'listing_urls',
        ],
        'components' => [
            'name', 'percentage', 'duration_years', 'base_amount', 'annual_depreciation',
            'base_source', 'depreciation_start_date', 'cerfa_category',
            'opening_accumulated_depreciation', 'opening_accumulated_year', 'sort_order',
        ],
        'works' => [
            'description', 'amount', 'tva_rate', 'work_date', 'duration_years',
            'is_dedicated', 'annual_depreciation', 'depreciation_source',
            'opening_accumulated_depreciation', 'opening_accumulated_year', 'cerfa_category',
        ],
        'furniture' => [
            'description', 'amount', 'tva_rate', 'purchase_date', 'duration_years',
            'is_dedicated', 'is_second_hand', 'annual_depreciation', 'depreciation_source',
            'opening_accumulated_depreciation', 'opening_accumulated_year', 'cerfa_category',
        ],
        'leases' => [
            'tenant_name', 'start_date', 'end_date', 'rent_amount', 'charges_amount',
            'charges_mode', 'due_day', 'notes',
        ],
        'incomes' => [
            'income_date', 'paid_date', 'amount', 'charges_amount', 'tva_rate', 'platform_fee',
            'tourist_tax', 'source', 'reservation_ref', 'guest_name', 'checkin_date',
            'checkout_date', 'notes', 'nature',
        ],
        'expenses' => [
            'expense_date', 'amount', 'tva_rate', 'category', 'description',
            'is_dedicated', 'business_use_bp', 'recurring_type', 'notes',
        ],
        'loans' => [
            'bank_name', 'amount', 'annual_rate', 'duration_months', 'start_date',
            'first_payment_date', 'monthly_payment', 'insurance_monthly', 'insurance_type', 'insurance_rate',
            'is_dedicated', 'schedule_source', 'fees_amount', 'fees_paid_on',
            'fees_spread_method', 'early_repayment_date', 'early_repayment_amount',
        ],
    ];

    /**
     * Construit la représentation JSON-able du dossier d'un utilisateur.
     *
     * @return array<string, mixed>
     */
    public function export(User $user, ?DossierFiles $files = null): array
    {
        $files ??= app(DossierFiles::class);

        $properties = Property::withoutGlobalScopes()
            ->where('user_id', $user->id)
            ->orderBy('id')
            ->with([
                'components' => fn ($q) => $q->withoutGlobalScopes()->reorder()->orderBy('sort_order')->orderBy('id'),
                'works' => fn ($q) => $q->withoutGlobalScopes()->reorder()->orderBy('id'),
                'furniture' => fn ($q) => $q->withoutGlobalScopes()->reorder()->orderBy('id'),
                'leases' => fn ($q) => $q->withoutGlobalScopes()->reorder()->orderBy('id'),
                'incomes' => fn ($q) => $q->withoutGlobalScopes()->reorder()->orderBy('id'),
                'expenses' => fn ($q) => $q->withoutGlobalScopes()->reorder()->orderBy('id'),
                'loans' => fn ($q) => $q->withoutGlobalScopes()->reorder()->orderBy('id'),
            ])
            ->get();

        return [
            'schema_version' => self::SCHEMA_VERSION,
            'exported_at'    => now()->toIso8601String(),
            'application'    => 'openlmnp',
            // L'e-mail sert au CONTRÔLE D'APPARTENANCE à l'import, jamais à créer un compte.
            'owner'          => ['email' => $user->email, 'name' => $user->name],
            'properties'     => $properties->map(fn (Property $p) => [
                ...$this->pick($p, self::COLUMNS['properties']),
                'components' => $p->components->map(fn ($c) => $this->pick($c, self::COLUMNS['components']))->values()->all(),
                'works'      => $p->works->map(fn ($w) => $this->pick($w, self::COLUMNS['works']))->values()->all(),
                'furniture'  => $p->furniture->map(fn ($f) => $this->pick($f, self::COLUMNS['furniture']))->values()->all(),
                'leases'     => $p->leases->map(fn ($l) => $this->pick($l, self::COLUMNS['leases']))->values()->all(),
                // Un loyer désigne son bail par sa position dans la liste du bien, jamais
                // par son identifiant : celui-ci change d'une instance à l'autre.
                'incomes'    => $p->incomes->map(fn (Income $i) => $this->pick($i, self::COLUMNS['incomes']) + [
                    'lease_index' => $this->leaseIndex($p, $i),
                ])->values()->all(),
                'expenses'   => $p->expenses->map(fn ($e) => $this->pick($e, self::COLUMNS['expenses']))->values()->all(),
                'loans'      => $p->loans->map(fn (Loan $l) => $this->pick($l, self::COLUMNS['loans']) + ($l->hasImportedSchedule()
                    ? ['payments' => $l->payments()->withoutGlobalScopes()->reorder()->orderBy('month_number')->get()
                        ->map(fn ($payment) => $this->pick($payment, self::PAYMENT_COLUMNS))->values()->all()]
                    : []) + ['insurance_periods' => LoanInsurancePeriod::withoutGlobalScopes()->where('loan_id', $l->id)
                    ->orderBy('effective_date')->orderBy('id')->get()
                    ->map(fn ($period) => $this->pick($period, self::INSURANCE_COLUMNS))->values()->all()])->values()->all(),
                'photo'      => $files->describe($p->photo_path, $user),
            ])->values()->all(),
            'profile'        => $this->pick($user, self::PROFILE_COLUMNS),
            'fiscal_years'   => $this->exportFiscalYears($user, $properties->pluck('id')->flip()->all()),
            'documents'      => $this->exportDocuments($user, $properties, $files),
        ];
    }

    /**
     * @param  array<int, int>  $propertyIndex  identifiant du bien => position dans l'archive
     * @return list<array<string, mixed>>
     */
    private function exportFiscalYears(User $user, array $propertyIndex): array
    {
        return $this->fiscalYears($user)->map(fn (FiscalYear $exercise) => $this->pick($exercise, self::FISCAL_YEAR_COLUMNS, 'Y-m-d H:i:s') + [
            // Témoin : ce qu'un recalcul donne ICI, à comparer après l'import. Jamais écrit.
            'computed' => app(FiscalYearService::class)->computeTotals($exercise),
            'entries' => AccountingEntry::withoutGlobalScopes()->where('fiscal_year_id', $exercise->id)->orderBy('id')->get()
                ->map(fn (AccountingEntry $entry) => $this->pick($entry, self::ENTRY_COLUMNS) + [
                    'property' => $propertyIndex[$entry->property_id ?? 0] ?? null,
                ])->values()->all(),
        ])->values()->all();
    }

    /** @return \Illuminate\Support\Collection<int, FiscalYear> */
    private function fiscalYears(User $user): \Illuminate\Support\Collection
    {
        return FiscalYear::withoutGlobalScopes()->where('user_id', $user->id)->orderBy('year')->get()
            ->each(fn (FiscalYear $exercise) => $exercise->setRelation('user', $user));
    }

    /**
     * Justificatifs, chacun désigné par la position de son porteur.
     *
     * @param  \Illuminate\Support\Collection<int, Property>  $properties
     * @return list<array<string, mixed>>
     */
    private function exportDocuments(User $user, \Illuminate\Support\Collection $properties, DossierFiles $files): array
    {
        $rows = [];

        foreach ($properties as $i => $property) {
            foreach (self::DOCUMENT_LISTS as $owner => $list) {
                $positions = $property->{$list}->pluck('id')->flip();
                $documents = Document::where('documentable_type', DocumentOwners::classFor($owner))
                    ->whereIn('documentable_id', $positions->keys())
                    ->orderBy('sort_order')->orderBy('id')->get()
                    ->sortBy(fn (Document $document) => $positions[$document->documentable_id])->values();

                foreach ($documents as $document) {
                    $rows[] = ['property' => $i, 'owner' => $owner, 'item' => $positions[$document->documentable_id]]
                        + $this->pick($document, self::DOCUMENT_COLUMNS)
                        + ($files->describe($document->file_path, $user) ?? ['file' => null, 'sha256' => null]);
                }
            }
        }

        return $rows;
    }

    /**
     * Fichiers annoncés par l'archive, photos comprises.
     *
     * @return array{available: int, missing: int}
     */
    public static function announcedFiles(array $payload): array
    {
        $entries = collect($payload['documents'] ?? [])
            ->merge(collect($payload['properties'] ?? [])->pluck('photo'))
            ->filter(fn ($entry) => filled($entry['file'] ?? null));
        $available = $entries->filter(fn ($entry) => filled($entry['sha256'] ?? null))->count();

        return ['available' => $available, 'missing' => $entries->count() - $available];
    }

    /**
     * Recrée le dossier décrit par l'archive sur le compte indiqué.
     *
     * @param  array<string, mixed>  $payload
     * @param  string|null  $documentsDirectory  dossier `documents/` produit par l'export
     * @param  bool  $withoutDocuments  importer sans les justificatifs que l'archive annonce
     * @return array<string, int>
     *
     * @throws \RuntimeException archive illisible, version inconnue, ou appartenance en défaut
     */
    public function import(User $user, array $payload, bool $allowForeignOwner = false, ?string $documentsDirectory = null, bool $withoutDocuments = false): array
    {
        $version = $payload['schema_version'] ?? null;

        if (! is_int($version)) {
            throw new \RuntimeException('Archive invalide : aucun numéro de version (`schema_version`).');
        }

        if ($version > self::SCHEMA_VERSION) {
            throw new \RuntimeException(sprintf(
                'Archive en version %d, cette instance ne sait lire que jusqu\'à la version %d. '
                . 'Mettez OpenLMNP à jour plutôt que d\'importer partiellement.',
                $version,
                self::SCHEMA_VERSION,
            ));
        }

        // Contrôle d'appartenance : une archive porte l'e-mail de son propriétaire. Importer
        // le dossier de quelqu'un d'autre est possible (migration entre instances), mais
        // jamais par mégarde — il faut le dire explicitement.
        $owner = $payload['owner']['email'] ?? null;

        if ($owner !== null && $owner !== $user->email && ! $allowForeignOwner) {
            throw new \RuntimeException(sprintf(
                'Cette archive appartient à %s, et vous importez dans le compte %s. '
                . 'Relancez avec --force si c\'est voulu.',
                $owner,
                $user->email,
            ));
        }

        $this->assertCompatible($user, $payload);

        $withFiles = ! $withoutDocuments && self::announcedFiles($payload)['available'] > 0;

        if ($withFiles) {
            if ($documentsDirectory === null) {
                throw new \RuntimeException(
                    'Cette archive annonce des justificatifs. Indiquez leur dossier avec --documents, '
                    . 'ou importez sans eux avec --sans-documents.'
                );
            }

            DossierFiles::assertWritable($user);

            // Tous les fichiers sont contrôlés AVANT la première écriture.
            $this->assertFiles($payload, $documentsDirectory);
        }

        $counts = array_fill_keys(
            ['properties', 'components', 'works', 'furniture', 'leases', 'incomes', 'expenses', 'loans', 'fiscal_years', 'documents'],
            0,
        );
        $stored = [];
        $store = function (?array $entry, string $folder) use ($withFiles, $documentsDirectory, $user, &$stored): ?string {
            if (! $withFiles || blank($entry['sha256'] ?? null)) {
                return null;
            }

            return $stored[] = DossierFiles::store(DossierFiles::locate($documentsDirectory, $entry), $entry['file'], $folder, $user);
        };

        // Tout ou rien : une comptabilité à moitié importée est pire qu'un import refusé.
        try {
            DB::transaction(function () use ($user, $payload, $store, &$counts) {
                $this->restore($user, $payload, $store, $counts);
            });
        } catch (\Throwable $exception) {
            // La base est revenue en arrière, les fichiers doivent suivre.
            Storage::disk('local')->delete($stored);

            throw $exception;
        }

        return $counts;
    }

    /**
     * Refuse ce qui mélangerait deux dossiers : même exercice des deux côtés, ou identité
     * différente déjà remplie sur le compte de destination.
     */
    public function assertCompatible(User $user, array $payload): void
    {
        $years = array_column($payload['fiscal_years'] ?? [], 'year');

        if (count($years) !== count(array_unique($years))) {
            throw new \RuntimeException('Archive invalide : deux exercices portent la même année.');
        }

        $existing = FiscalYear::withoutGlobalScopes()->where('user_id', $user->id)->whereIn('year', $years)->orderBy('year')->pluck('year')->all();

        if ($existing !== []) {
            throw new \RuntimeException(sprintf(
                'Le compte %s a déjà un exercice %s. Importez dans un compte qui ne l\'a pas encore.',
                $user->email,
                implode(', ', $existing),
            ));
        }

        foreach ($this->only($payload['profile'] ?? [], self::PROFILE_COLUMNS) as $column => $value) {
            $current = $user->{$column};

            // Un dossier individuel n'entre pas non plus dans le compte d'une indivision.
            if (! empty($current) && (! empty($value) || $column === 'is_indivision') && $current != $value) {
                throw new \RuntimeException(sprintf(
                    'L\'identité du dossier (%s) est déjà remplie dans le compte %s et diffère de celle de l\'archive.',
                    ['siren' => 'SIREN', 'is_indivision' => 'indivision', 'co_owners' => 'indivisaires', 'loan_fees_spread_from' => 'étalement des frais d\'emprunt'][$column],
                    $user->email,
                ));
            }
        }
    }

    /** Chaque fichier annoncé est présent et identique à celui de l'export. */
    public function assertFiles(array $payload, string $directory): void
    {
        foreach ([...($payload['documents'] ?? []), ...array_column($payload['properties'] ?? [], 'photo')] as $entry) {
            filled($entry['sha256'] ?? null) && DossierFiles::locate($directory, $entry);
        }
    }

    /**
     * @param  callable(?array, string): ?string  $store
     * @param  array<string, int>  $counts
     */
    private function restore(User $user, array $payload, callable $store, array &$counts): void
    {
        $propertyIds = [];
        $ids = [];

        foreach ($payload['properties'] ?? [] as $row) {
            $property = Property::forceCreate(
                ['user_id' => $user->id, 'photo_path' => $store($row['photo'] ?? null, 'photos-biens')]
                    + $this->only($row, self::COLUMNS['properties']),
            );
            $i = count($propertyIds);
            $propertyIds[] = $property->id;
            $counts['properties']++;

            foreach ($row['components'] ?? [] as $child) {
                $this->write(PropertyComponent::class, $property, $child, self::COLUMNS['components']);
                $counts['components']++;
            }

            foreach ($row['works'] ?? [] as $child) {
                $ids[$i]['works'][] = $this->write(PropertyWork::class, $property, $child, self::COLUMNS['works'])->id;
                $counts['works']++;
            }

            foreach ($row['furniture'] ?? [] as $child) {
                $ids[$i]['furniture'][] = $this->write(Furniture::class, $property, $child, self::COLUMNS['furniture'])->id;
                $counts['furniture']++;
            }

            // Les baux avant les recettes : un loyer se rattache au sien par sa position.
            $leaseIds = [];

            foreach ($row['leases'] ?? [] as $child) {
                $leaseIds[] = $this->write(Lease::class, $property, $child, self::COLUMNS['leases'])->id;
                $counts['leases']++;
            }

            $ids[$i]['leases'] = $leaseIds;

            foreach ($row['incomes'] ?? [] as $child) {
                $ids[$i]['incomes'][] = $this->write(Income::class, $property, $child, self::COLUMNS['incomes'], [
                    'lease_id' => $this->leaseId($child, $leaseIds, $property),
                ])->id;
                $counts['incomes']++;
            }

            foreach ($row['expenses'] ?? [] as $child) {
                $ids[$i]['expenses'][] = $this->write(Expense::class, $property, $child, self::COLUMNS['expenses'])->id;
                $counts['expenses']++;
            }

            foreach ($row['loans'] ?? [] as $child) {
                $loan = $this->write(Loan::class, $property, $child, self::COLUMNS['loans']);

                // Avant le tableau : ses échéances portent l'assurance en vigueur à leur date.
                foreach ($child['insurance_periods'] ?? [] as $period) {
                    LoanInsurancePeriod::forceCreate(['loan_id' => $loan->id] + $this->only($period, self::INSURANCE_COLUMNS));
                }

                $this->restoreSchedule($loan, $child['payments'] ?? []);
                $counts['loans']++;
            }
        }

        $counts['documents'] = $this->restoreDocuments($payload['documents'] ?? [], $ids, $store);

        $profile = array_filter($this->only($payload['profile'] ?? [], self::PROFILE_COLUMNS), fn ($value) => ! empty($value));
        $profile === [] || $user->forceFill($profile)->save();

        // En dernier : aucune écriture ci-dessus ne doit pouvoir les recalculer.
        foreach ($payload['fiscal_years'] ?? [] as $row) {
            $this->restoreFiscalYear($user, $row, $propertyIds);
            $counts['fiscal_years']++;
        }
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  array<int, array<string, list<int>>>  $ids  identifiants recréés, par bien et par liste
     * @param  callable(?array, string): ?string  $store
     */
    private function restoreDocuments(array $rows, array $ids, callable $store): int
    {
        $count = 0;

        foreach ($rows as $row) {
            $list = self::DOCUMENT_LISTS[$row['owner'] ?? ''] ?? null;
            $id = $ids[$row['property'] ?? -1][$list ?? ''][$row['item'] ?? -1]
                ?? throw new \RuntimeException('Archive invalide : un justificatif désigne un élément que l\'archive ne contient pas.');

            if (($path = $store($row, 'pieces-comptables')) === null) {
                continue;
            }

            // Sans événement : une pièce reprise n'est pas une pièce nouvelle.
            Document::withoutEvents(fn () => Document::forceCreate([
                'documentable_type' => DocumentOwners::classFor($row['owner']),
                'documentable_id' => $id,
                'file_path' => $path,
            ] + $this->only($row, self::DOCUMENT_COLUMNS)));
            $count++;
        }

        return $count;
    }

    /** @param  list<int>  $propertyIds */
    private function restoreFiscalYear(User $user, array $row, array $propertyIds): void
    {
        // Sans événement : un exercice repris clôturé n'est pas une clôture faite aujourd'hui.
        $exercise = FiscalYear::withoutEvents(fn () => FiscalYear::forceCreate(
            ['user_id' => $user->id] + $this->only($row, self::FISCAL_YEAR_COLUMNS),
        ));

        foreach ($row['entries'] ?? [] as $entry) {
            $index = $entry['property'] ?? null;

            AccountingEntry::forceCreate([
                'fiscal_year_id' => $exercise->id,
                'property_id' => $index === null ? null : ($propertyIds[$index]
                    ?? throw new \RuntimeException('Archive invalide : une écriture désigne un bien que l\'archive ne contient pas.')),
            ] + $this->only($entry, self::ENTRY_COLUMNS));
        }
    }

    /**
     * Compare, sans rien écrire, un recalcul fait ici à celui fait à l'export.
     *
     * Un écart veut dire qu'une donnée s'est perdue en route, que le compte portait déjà
     * d'autres biens, ou que les deux installations ne calculent pas avec la même version.
     *
     * @return list<array{year: int, column: string, source: mixed, here: mixed}>
     */
    public function differences(User $user, array $payload): array
    {
        $expected = collect($payload['fiscal_years'] ?? [])->keyBy('year');
        $differences = [];

        foreach ($this->fiscalYears($user) as $exercise) {
            $source = $expected[$exercise->year]['computed'] ?? null;

            if ($source === null) {
                continue;
            }

            foreach (app(FiscalYearService::class)->computeTotals($exercise) as $column => $here) {
                if (array_key_exists($column, $source) && $source[$column] != $here) {
                    $differences[] = ['year' => (int) $exercise->year, 'column' => $column, 'source' => $source[$column], 'here' => $here];
                }
            }
        }

        return $differences;
    }

    /**
     * Écrit une ligne fille en `forceCreate`.
     *
     * ⚠️ `forceCreate` et non `create` : plusieurs de ces colonnes ne sont pas assignables
     * en masse (`annual_depreciation` l'est, mais pas toutes), et une colonne ignorée en
     * silence par le `$fillable` rendrait l'aller-retour non identique — sans lever la
     * moindre erreur.
     */
    private function write(string $model, Property $property, array $row, array $columns, array $links = []): Model
    {
        return $model::forceCreate(['property_id' => $property->id] + $links + $this->only($row, $columns));
    }

    /**
     * Position, dans la liste du bien, du bail qui a généré la recette.
     *
     * Un loyer déplacé à la main vers un autre bien garde un bail qui n'est pas dans la
     * liste : il sort de l'archive sans lien plutôt que de la rendre illisible à l'import.
     */
    private function leaseIndex(Property $property, Income $income): ?int
    {
        if ($income->lease_id === null) {
            return null;
        }

        $index = $property->leases->search(fn (Lease $lease) => $lease->id === $income->lease_id);

        return $index === false ? null : $index;
    }

    /**
     * Le bail d'une recette, retrouvé par sa position dans la liste du bien.
     *
     * Une position qui ne désigne aucun bail n'est pas ignorée : rattacher le loyer à rien
     * le ferait passer pour une recette saisie à la main, et le bail le regénérerait.
     *
     * @param  list<int>  $leaseIds
     */
    private function leaseId(array $income, array $leaseIds, Property $property): ?int
    {
        $index = $income['lease_index'] ?? null;

        if ($index === null) {
            return null;
        }

        if (! is_int($index) || ! isset($leaseIds[$index])) {
            throw new \RuntimeException(sprintf(
                'Archive invalide : une recette du bien « %s » désigne le bail n° %s, que l\'archive ne contient pas.',
                $property->name,
                is_scalar($index) ? (string) $index : '?',
            ));
        }

        return $leaseIds[$index];
    }

    /**
     * Le tableau d'amortissement d'un emprunt importé : celui de la banque s'il voyage dans
     * l'archive, sinon recalculé — un emprunt sans échéance ne porte ni intérêts ni assurance.
     *
     * @param  list<array<string, mixed>>  $payments
     */
    private function restoreSchedule(Loan $loan, array $payments): void
    {
        if ($payments === []) {
            // Sans échéances dans l'archive (format 1, ou tableau calculé), on le calcule.
            $loan->forceFill(['schedule_source' => Loan::SCHEDULE_COMPUTED])->save();
            app(LoanService::class)->generateSchedule($loan, force: true);

            return;
        }

        foreach ($payments as $payment) {
            LoanPayment::forceCreate(['loan_id' => $loan->id] + $this->only($payment, self::PAYMENT_COLUMNS));
        }
    }

    /**
     * Valeurs exportables d'un modèle, dates normalisées en `Y-m-d`.
     *
     * @return array<string, mixed>
     */
    private function pick(object $model, array $columns, string $dateFormat = 'Y-m-d'): array
    {
        $data = [];

        foreach ($columns as $column) {
            $value = $model->$column;

            $data[$column] = $value instanceof \DateTimeInterface
                ? $value->format($dateFormat)
                : $value;
        }

        return $data;
    }

    /**
     * Colonnes retenues d'une ligne d'archive, dans l'ordre du contrat.
     *
     * Une colonne absente du fichier vaut `null` plutôt que de faire échouer l'import :
     * c'est ce qui permet de relire une archive produite par une version ANTÉRIEURE, qui
     * ne connaissait pas encore la colonne.
     *
     * @return array<string, mixed>
     */
    private function only(array $row, array $columns): array
    {
        $data = [];

        foreach ($columns as $column) {
            if (array_key_exists($column, $row)) {
                $data[$column] = $row[$column];
            }
        }

        return $data;
    }
}
