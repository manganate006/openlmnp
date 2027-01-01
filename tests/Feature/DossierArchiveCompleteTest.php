<?php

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
use App\Models\Property;
use App\Models\PropertyComponent;
use App\Models\PropertyWork;
use App\Models\User;
use App\Services\Csv\DossierArchive;
use App\Services\DepreciationService;
use App\Services\FecService;
use App\Services\FiscalYearService;
use App\Services\LoanService;
use App\Services\Vault\DocumentCipher;
use App\Services\Vault\VaultKeyManager;
use App\Support\DocumentOwners;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Format 11 : le dossier ENTIER change d'installation (exercices et écritures, indivisaires,
 * justificatifs, assurances de prêt). Ce qui se perd ici se perd sans bruit, et se découvre à
 * la déclaration : chaque famille de données a son test, et un garde-fou refuse les oublis.
 */
beforeEach(function () {
    Storage::fake('local');
    config()->set('vault.kdf', 'test');

    $this->archive = app(DossierArchive::class);
    $this->directory = sys_get_temp_dir() . '/olmnp-complet-' . Str::random(12);
    $this->source = User::factory()->create([
        'email' => 'source@example.test',
        'siren' => '123456782',
        'is_indivision' => true,
        'co_owners' => [
            ['name' => 'Alix Exemple', 'address' => '1 rue Test', 'birth' => null, 'tax_id' => null, 'share_bp' => 5000],
            ['name' => 'Camille Exemple', 'address' => null, 'birth' => null, 'tax_id' => null, 'share_bp' => 3000],
            ['name' => 'Sacha Exemple', 'address' => null, 'birth' => null, 'tax_id' => null, 'share_bp' => 2000],
        ],
        'loan_fees_spread_from' => 2024,
    ]);
    $this->target = User::factory()->create(['email' => 'cible@example.test', 'siren' => null]);
    $this->property = dossierComplet($this->source);
});

afterEach(fn () => File::deleteDirectory($this->directory));

function dossierComplet(User $user): Property
{
    $photo = "documents/{$user->id}/photos-biens/photo.jpg";
    Storage::disk('local')->put($photo, 'photo');

    $property = Property::forceCreate([
        'user_id' => $user->id, 'name' => 'Gîte', 'address' => '1 rue Test', 'city' => 'Paris',
        'postal_code' => '75001', 'type' => 'apartment', 'total_area' => 100, 'rented_area' => 100,
        'acquisition_date' => '2020-01-01', 'acquisition_price' => 20000000, 'notary_fees' => 0,
        'agency_fees' => 0, 'land_percentage' => 20, 'rental_start_date' => '2024-01-01',
        'rental_type' => 'seasonal', 'tva_regime' => Property::TVA_EXEMPT,
        'insee_code' => '75101', 'dpe_class' => 'D', 'dpe_number' => '2475E0000000A',
        'dpe_established_at' => '2024-02-01', 'dpe_valid_until' => '2034-01-31',
        'listing_urls' => [['url' => 'https://example.test/annonce']], 'photo_path' => $photo,
    ]);
    app(DepreciationService::class)->generateDefaultComponents($property);

    $work = PropertyWork::create(['property_id' => $property->id, 'description' => 'Salle de bain', 'amount' => 900000,
        'tva_rate' => 0, 'work_date' => '2024-02-01', 'duration_years' => 10, 'is_dedicated' => true,
        'cerfa_category' => PropertyComponent::CERFA_CATEGORY_FITTINGS]);
    $furniture = Furniture::create(['property_id' => $property->id, 'description' => 'Chaudière', 'amount' => 300000,
        'tva_rate' => 0, 'purchase_date' => '2024-02-01', 'duration_years' => 10, 'is_dedicated' => true,
        'cerfa_category' => PropertyComponent::CERFA_CATEGORY_INSTALLATIONS]);
    $lease = Lease::create(['property_id' => $property->id, 'tenant_name' => 'Locataire', 'start_date' => '2025-01-01',
        'end_date' => '2025-12-31', 'rent_amount' => 50000, 'charges_amount' => 0, 'charges_mode' => array_key_first(Lease::chargesModeLabels()), 'due_day' => 1]);
    $income = Income::create(['property_id' => $property->id, 'income_date' => '2024-07-15', 'amount' => 600000,
        'tva_rate' => 0, 'platform_fee' => 0, 'tourist_tax' => 0, 'source' => Income::SOURCE_DIRECT]);
    Income::create(['property_id' => $property->id, 'income_date' => '2025-08-15', 'amount' => 100000, 'tva_rate' => 0,
        'platform_fee' => 0, 'tourist_tax' => 0, 'source' => Income::SOURCE_OTHER, 'nature' => Income::NATURE_PRIVATE_USE]);
    // Plus de charges que de recettes en 2024 : un déficit à reporter.
    $expense = Expense::create(['property_id' => $property->id, 'expense_date' => '2024-03-15', 'amount' => 900000,
        'tva_rate' => 0, 'category' => Expense::CATEGORY_MAINTENANCE, 'description' => 'Toiture', 'is_dedicated' => true]);

    $loan = Loan::create(['property_id' => $property->id, 'bank_name' => 'Banque', 'amount' => 10000000, 'annual_rate' => 2,
        'duration_months' => 240, 'start_date' => '2024-01-01', 'monthly_payment' => 50588, 'insurance_type' => 'fixed',
        'insurance_monthly' => 3000, 'insurance_rate' => 0, 'is_dedicated' => true]);
    LoanInsurancePeriod::create(['loan_id' => $loan->id, 'effective_date' => '2024-07-01', 'insurance_type' => 'fixed',
        'insurance_monthly' => 1000, 'insurance_rate' => 0]);
    app(LoanService::class)->generateSchedule($loan->fresh(), force: true);

    // Une pièce par porteur, dont deux du même nom rangées dans deux dossiers.
    foreach ([['a', $expense], ['b', $furniture], ['c', $work], ['d', $income], ['e', $lease]] as $n => [$folder, $owner]) {
        $name = $n < 2 ? 'facture.pdf' : "piece-{$folder}.pdf";
        $path = "documents/{$user->id}/{$folder}/{$name}";
        Storage::disk('local')->put($path, "contenu {$folder}");
        $owner->documents()->create(['label' => "Pièce {$folder}", 'amount' => 1234, 'document_date' => '2024-03-15', 'file_path' => $path, 'sort_order' => 0]);
    }

    $service = app(FiscalYearService::class);
    $closed = $service->getOrCreate($user, 2024);
    $closed->update(['status' => FiscalYear::STATUS_CLOSED, 'tax_return_generated_at' => '2025-04-02 10:11:12',
        'transmitted_at' => '2025-05-03 08:00:00', 'ack_number' => 'ACK-1']);
    $service->getOrCreate($user, 2025);

    return $property;
}

/** Export par la commande : rend le contenu du JSON. */
function exportComplet(object $test): array
{
    $test->artisan('openlmnp:export-dossier', ['email' => 'source@example.test', '--output' => $test->directory . '/dossier.json', '--documents' => true])
        ->assertExitCode(0);

    return json_decode((string) file_get_contents($test->directory . '/dossier.json'), true);
}

it('rend le même dossier après un aller-retour complet, fichiers compris', function () {
    $first = exportComplet($this);

    expect($first['fiscal_years'])->toHaveCount(2)
        ->and($first['documents'])->toHaveCount(5)
        ->and($first['fiscal_years'][0]['deficit_carryforward'])->toBeGreaterThan(0)
        ->and($first['fiscal_years'][0]['entries'])->not->toBeEmpty();

    $this->archive->import($this->target, $first, true, $this->directory . '/documents');

    $second = json_decode(json_encode($this->archive->export($this->target->fresh())), true);
    unset($first['exported_at'], $first['owner'], $second['exported_at'], $second['owner']);

    expect($second)->toEqual($first);
});

it('reprend les exercices tels quels, écritures et FEC compris, sans écart de recalcul', function () {
    $payload = exportComplet($this);
    $this->archive->import($this->target, $payload, true, $this->directory . '/documents');

    $of = fn (User $user, int $year) => FiscalYear::withoutGlobalScopes()->where('user_id', $user->id)->where('year', $year)->firstOrFail();
    $closed = $of($this->target, 2024);

    expect($closed->status)->toBe(FiscalYear::STATUS_CLOSED)
        ->and($closed->ack_number)->toBe('ACK-1')
        ->and($closed->tax_return_generated_at->format('Y-m-d H:i:s'))->toBe('2025-04-02 10:11:12')
        ->and($closed->deficit_detail)->toEqual($of($this->source, 2024)->deficit_detail)
        ->and($of($this->target, 2025)->status)->toBe(FiscalYear::STATUS_DRAFT)
        ->and(app(FecService::class)->render($closed))->toBe(app(FecService::class)->render($of($this->source, 2024)))
        ->and($this->archive->differences($this->target->fresh(), $payload))->toBe([]);
});

it('reprend le SIREN, les trois indivisaires et l\'étalement des frais d\'emprunt', function () {
    $this->archive->import($this->target, exportComplet($this), true, $this->directory . '/documents');
    $target = $this->target->fresh();

    expect($target->siren)->toBe('123456782')
        ->and($target->is_indivision)->toBeTrue()
        ->and(array_column($target->co_owners, 'share_bp'))->toBe([5000, 3000, 2000])
        ->and($target->loan_fees_spread_from)->toBe(2024)
        ->and($target->email)->toBe('cible@example.test');
});

it('recalcule le tableau du prêt avec le changement d\'assurance', function () {
    $this->archive->import($this->target, exportComplet($this), true, $this->directory . '/documents');

    $insurance = fn (User $user) => LoanPayment::withoutGlobalScopes()
        ->whereIn('loan_id', Loan::withoutGlobalScopes()->whereIn('property_id', $user->properties()->withoutGlobalScopes()->pluck('id'))->pluck('id'))
        ->orderBy('month_number')->pluck('insurance_amount')->all();

    expect($insurance($this->target))->toBe($insurance($this->source))
        ->and($insurance($this->target)[0])->toBe(3000)
        ->and($insurance($this->target)[11])->toBe(1000);
});

it('rattache chaque justificatif au bon élément, même deux du même nom', function () {
    $this->archive->import($this->target, exportComplet($this), true, $this->directory . '/documents');
    $owned = DocumentOwners::ownedIds($this->target->properties()->withoutGlobalScopes()->pluck('id'));
    $seen = [];

    foreach ($owned as $class => $ids) {
        foreach (Document::where('documentable_type', $class)->whereIn('documentable_id', $ids)->get() as $document) {
            expect($document->file_path)->toStartWith("documents/{$this->target->id}/");
            $seen[class_basename($class)] = Storage::disk('local')->get($document->file_path);
        }
    }

    expect($seen)->toEqual(['Expense' => 'contenu a', 'Furniture' => 'contenu b', 'PropertyWork' => 'contenu c', 'Income' => 'contenu d', 'Lease' => 'contenu e'])
        ->and(Storage::disk('local')->get($this->target->properties()->withoutGlobalScopes()->first()->photo_path))->toBe('photo');
});

it('exige les fichiers annoncés, ou un renoncement explicite', function () {
    exportComplet($this);
    $json = $this->directory . '/dossier.json';

    $this->artisan('openlmnp:import-dossier', ['email' => 'cible@example.test', 'file' => $json, '--force' => true])
        ->expectsOutputToContain('--sans-documents')->assertExitCode(1);
    expect($this->target->properties()->withoutGlobalScopes()->count())->toBe(0);

    $this->artisan('openlmnp:import-dossier', ['email' => 'cible@example.test', 'file' => $json, '--force' => true, '--sans-documents' => true])
        ->expectsOutputToContain('le même résultat')->assertExitCode(0);
    expect($this->target->properties()->withoutGlobalScopes()->count())->toBe(1)
        ->and(Document::count())->toBe(5);
});

it('importe par la commande, et le contrôle à blanc n\'écrit rien', function () {
    exportComplet($this);
    $arguments = ['email' => 'cible@example.test', 'file' => $this->directory . '/dossier.json', '--force' => true, '--documents' => $this->directory . '/documents'];

    $this->artisan('openlmnp:import-dossier', $arguments + ['--dry-run' => true])
        ->expectsOutputToContain('2024 (clôturé), 2025 (brouillon)')->assertExitCode(0);
    expect($this->target->properties()->withoutGlobalScopes()->count())->toBe(0);

    $this->artisan('openlmnp:import-dossier', $arguments)->expectsOutputToContain('le même résultat')->assertExitCode(0);
    expect(Document::count())->toBe(10);
});

it('refuse un fichier modifié, absent, lié ou au nom piégé, sans rien écrire', function (string $case, string $message) {
    $payload = exportComplet($this);
    $directory = $this->directory . '/documents';
    $file = $directory . '/' . $payload['documents'][0]['file'];

    match ($case) {
        'modifié' => file_put_contents($file, 'autre'),
        'absent' => unlink($file),
        'lien' => rename($file, $this->directory . '/cible.pdf') && symlink($this->directory . '/cible.pdf', $file),
        'remontant' => copy($file, $this->directory . '/facture.pdf') && $payload['documents'][0]['file'] = '../facture.pdf',
    };

    expect(fn () => $this->archive->import($this->target, $payload, true, $directory))->toThrow(RuntimeException::class, $message)
        ->and($this->target->properties()->withoutGlobalScopes()->count())->toBe(0)
        ->and(Storage::disk('local')->allFiles("documents/{$this->target->id}"))->toBe([]);
})->with([['modifié', 'modifié ou abîmé'], ['absent', 'absent du dossier'], ['lien', 'absent du dossier'], ['remontant', 'nom de fichier refusé']]);

it('ne laisse ni ligne ni fichier quand l\'import échoue en route', function () {
    $payload = exportComplet($this);
    $payload['fiscal_years'][1]['entries'][0]['property'] = 99;

    expect(fn () => $this->archive->import($this->target, $payload, true, $this->directory . '/documents'))->toThrow(RuntimeException::class, 'une écriture désigne un bien')
        ->and($this->target->properties()->withoutGlobalScopes()->count())->toBe(0)
        ->and(FiscalYear::withoutGlobalScopes()->where('user_id', $this->target->id)->count())->toBe(0)
        ->and($this->target->fresh()->siren)->toBeNull()
        ->and(Storage::disk('local')->allFiles("documents/{$this->target->id}"))->toBe([]);
});

it('refuse un compte qui a déjà le même exercice ou une autre identité', function () {
    $payload = exportComplet($this);

    $this->target->update(['siren' => '987654324']);
    expect(fn () => $this->archive->import($this->target->fresh(), $payload, true, $this->directory . '/documents'))->toThrow(RuntimeException::class, 'SIREN');

    $this->target->update(['siren' => null]);
    FiscalYear::create(['user_id' => $this->target->id, 'year' => 2025, 'status' => FiscalYear::STATUS_DRAFT]);
    expect(fn () => $this->archive->import($this->target->fresh(), $payload, true, $this->directory . '/documents'))->toThrow(RuntimeException::class, 'déjà un exercice 2025');
});

it('refuse d\'exporter des justificatifs chiffrés par le coffre-fort', function () {
    app(VaultKeyManager::class)->create($this->source, 'une phrase de passe solide');
    \App\Support\DocumentStorage::putProtected('secret', "documents/{$this->source->id}/a/facture.pdf", $this->source->fresh());

    $this->artisan('openlmnp:export-dossier', ['email' => 'source@example.test', '--output' => $this->directory . '/dossier.json', '--documents' => true])
        ->expectsOutputToContain('coffre-fort')->assertExitCode(1);
    expect(is_file($this->directory . '/dossier.json'))->toBeFalse();
});

it('chiffre les justificatifs à l\'arrivée quand le coffre-fort du compte est actif', function () {
    $payload = exportComplet($this);
    app(VaultKeyManager::class)->create($this->target, 'une phrase de passe solide');
    $this->archive->import($this->target->fresh(), $payload, true, $this->directory . '/documents');

    $files = Storage::disk('local')->allFiles("documents/{$this->target->id}");
    expect($files)->toHaveCount(6);
    foreach ($files as $file) {
        expect(app(DocumentCipher::class)->isEncryptedFile(Storage::disk('local')->path($file)))->toBeTrue();
    }
});

it('signale un justificatif introuvable au lieu de l\'oublier', function () {
    Storage::disk('local')->delete("documents/{$this->source->id}/c/piece-c.pdf");

    $this->artisan('openlmnp:export-dossier', ['email' => 'source@example.test', '--output' => $this->directory . '/dossier.json', '--documents' => true])
        ->expectsOutputToContain('piece-c.pdf')->assertExitCode(0);
    $this->artisan('openlmnp:import-dossier', ['email' => 'cible@example.test', 'file' => $this->directory . '/dossier.json', '--force' => true, '--documents' => $this->directory . '/documents'])
        ->expectsOutputToContain("déjà à l'export")->assertExitCode(0);
    expect(Document::count())->toBe(9);
});

it('signale un écart de recalcul sans modifier l\'exercice', function () {
    $payload = exportComplet($this);
    $payload['properties'][0]['expenses'][0]['amount'] = 100000;
    $this->archive->import($this->target, $payload, true, $this->directory . '/documents');

    $closed = FiscalYear::withoutGlobalScopes()->where('user_id', $this->target->id)->where('year', 2024)->first();

    expect(array_column($this->archive->differences($this->target->fresh(), $payload), 'column'))->toContain('total_expenses')
        ->and($closed->total_expenses)->toBe($payload['fiscal_years'][0]['total_expenses']);
});

it('lit toujours une archive au format 8, sans exercice ni justificatif', function () {
    $payload = exportComplet($this);
    $payload['schema_version'] = 8;
    unset($payload['profile'], $payload['fiscal_years'], $payload['documents'], $payload['properties'][0]['photo'], $payload['properties'][0]['loans'][0]['insurance_periods']);
    File::put($this->directory . '/v8.json', json_encode($payload));

    $this->artisan('openlmnp:import-dossier', ['email' => 'cible@example.test', 'file' => $this->directory . '/v8.json', '--force' => true])
        ->expectsOutputToContain('version antérieure')->assertExitCode(0);
    expect($this->target->properties()->withoutGlobalScopes()->count())->toBe(1);
});

// --- Garde-fou : une colonne ou une table nouvelle doit être reprise, ou écartée par écrit ---

it('exporte toute colonne remplissable, ou dit pourquoi elle ne l\'est pas', function (string $model, array $exported, array $excluded) {
    $forgotten = array_diff((new $model)->getFillable(), $exported, $excluded);

    expect(array_values($forgotten))->toBe([], 'Colonne à ajouter à DossierArchive (et changer SCHEMA_VERSION), ou à exclure ici.');
})->with([
    // Clés étrangères : refaites à l'import. Montants HT et TVA : recalculés à l'enregistrement.
    'bien' => [Property::class, DossierArchive::COLUMNS['properties'], ['user_id', 'photo_path']],
    'composant' => [PropertyComponent::class, DossierArchive::COLUMNS['components'], ['property_id']],
    'travaux' => [PropertyWork::class, DossierArchive::COLUMNS['works'], ['property_id', 'amount_ht', 'amount_tva']],
    'mobilier' => [Furniture::class, DossierArchive::COLUMNS['furniture'], ['property_id', 'amount_ht', 'amount_tva']],
    'bail' => [Lease::class, DossierArchive::COLUMNS['leases'], ['property_id']],
    'recette' => [Income::class, DossierArchive::COLUMNS['incomes'], ['property_id', 'lease_id', 'amount_ht', 'tva_collected']],
    'charge' => [Expense::class, DossierArchive::COLUMNS['expenses'], ['property_id', 'amount_ht', 'amount_tva']],
    'emprunt' => [Loan::class, DossierArchive::COLUMNS['loans'], ['property_id']],
    'échéance' => [LoanPayment::class, DossierArchive::PAYMENT_COLUMNS, ['loan_id']],
    'assurance' => [LoanInsurancePeriod::class, DossierArchive::INSURANCE_COLUMNS, ['loan_id']],
    'exercice' => [FiscalYear::class, DossierArchive::FISCAL_YEAR_COLUMNS, ['user_id', 'pdf_path', 'fec_path']],
    'écriture' => [AccountingEntry::class, DossierArchive::ENTRY_COLUMNS, ['fiscal_year_id', 'property_id']],
    'justificatif' => [Document::class, DossierArchive::DOCUMENT_COLUMNS, ['file_path']],
    // Compte : secrets, droits, réglages d'affichage et suivi de la démo restent sur place.
    'compte' => [User::class, DossierArchive::PROFILE_COLUMNS, [
        'name', 'email', 'password', 'is_admin', 'linked_dossier_quota', 'nav_mode', 'timezone', 'onboarding_dismissed_at',
        'whats_new_dismissed_version', 'last_seen_version', 'mcp_enabled', 'is_demo', 'demo_expires_at', 'feedback_prompted_at',
        'feedback_answered_at', 'demo_reminders_seen', 'demo_seed', 'demo_email', 'demo_email_consent_at', 'demo_newsletter_at',
        'demo_extended_at', 'demo_claim_token', 'demo_promoted_at', 'demo_seed_choice', 'demo_upsell_prompted_at', 'ai_api_key',
        'ai_consented_at', 'ai_data_access', 'ai_model_documents', 'ai_model_chat',
    ]],
]);

it('connaît tout porteur de justificatif', function () {
    expect(array_keys(DossierArchive::DOCUMENT_LISTS))->toEqualCanonicalizing(DocumentOwners::keys());
});

it('connaît toute table rattachée à un compte, un bien, un emprunt ou un exercice', function () {
    $known = [
        // Reprises.
        'properties', 'property_components', 'property_works', 'furniture', 'leases', 'incomes', 'expenses',
        'loans', 'loan_payments', 'loan_insurance_periods', 'fiscal_years', 'accounting_entries',
        // Propres à l'installation : sessions, jetons, badges, journaux, coffre-fort, invitations, accès.
        'sessions', 'user_badges', 'badge_progress', 'mcp_audit_logs', 'ai_usage_logs', 'ai_chat_reports', 'feedback',
        'invitations', 'document_vaults', 'linked_dossiers', 'linked_dossier_members', 'dossier_events', 'personal_access_tokens',
    ];
    $owned = collect(Schema::getTableListing(schemaQualified: false))
        ->filter(fn (string $table) => array_intersect(Schema::getColumnListing($table), ['user_id', 'property_id', 'loan_id', 'fiscal_year_id', 'dossier_user_id']) !== []);

    expect($owned->diff($known)->values()->all())->toBe([], 'Table à reprendre dans DossierArchive, ou à écarter ici.');
});
