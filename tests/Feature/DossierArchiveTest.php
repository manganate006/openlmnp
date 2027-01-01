<?php

use App\Models\Expense;
use App\Models\Furniture;
use App\Models\Income;
use App\Models\Lease;
use App\Models\Loan;
use App\Models\Property;
use App\Models\PropertyComponent;
use App\Models\PropertyWork;
use App\Models\User;
use App\Services\Csv\DossierArchive;
use App\Services\DepreciationService;
use App\Services\LeaseRentService;
use App\Support\DocumentStorage;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Export / import du dossier complet (lot 5).
 *
 * L'exigence qui compte tient en une phrase : **export → import → export doit rendre le
 * même document**. Sans elle, « vous pouvez partir avec vos données » est une phrase de
 * page d'accueil, pas une fonctionnalité — et personne ne s'apercevrait qu'une colonne
 * se perd en route avant d'en avoir besoin.
 */
function archiveProperty(User $user, string $name = 'Bien archive'): Property
{
    return Property::forceCreate([
        'user_id' => $user->id,
        'name' => $name,
        'address' => '1 rue Test',
        'city' => 'Paris',
        'postal_code' => '75001',
        'type' => 'apartment',
        'total_area' => 100,
        'rented_area' => 80,
        'acquisition_date' => '2020-01-01',
        'acquisition_price' => 20000000,
        'notary_fees' => 1500000,
        'agency_fees' => 0,
        'acquisition_fees_treatment' => Property::ACQUISITION_FEES_AMORTIZED,
        'acquisition_fees_duration' => 20,
        'land_percentage' => 20,
        'rental_start_date' => '2021-01-01',
        'rental_type' => 'seasonal',
        'tva_regime' => Property::TVA_EXEMPT,
        'is_primary_residence' => false,
        'notes' => 'Bien de démonstration, accents : é à ç œ',
    ]);
}

/** Un dossier garni : composants (dont colonnes de reprise), travaux, mobilier, flux. */
function fillDossier(Property $property): void
{
    app(DepreciationService::class)->generateDefaultComponents($property);

    PropertyComponent::withoutGlobalScopes()
        ->where('property_id', $property->id)
        ->where('name', 'Toiture')
        ->update([
            'depreciation_start_date' => '2022-07-01',
            'cerfa_category' => PropertyComponent::CERFA_CATEGORY_FITTINGS,
            'opening_accumulated_depreciation' => 123400,
            'opening_accumulated_year' => 2023,
        ]);

    PropertyWork::create([
        'property_id' => $property->id, 'description' => 'Réfection toiture',
        'amount' => 800000, 'tva_rate' => 0, 'work_date' => '2022-06-01',
        'duration_years' => 15, 'is_dedicated' => true,
        'depreciation_source' => PropertyWork::DEPRECIATION_SOURCE_MANUAL,
        'annual_depreciation' => 53211,
        'opening_accumulated_depreciation' => 106422,
        'opening_accumulated_year' => 2023,
    ]);

    Furniture::create([
        'property_id' => $property->id, 'description' => 'Canapé convertible',
        'amount' => 120000, 'tva_rate' => 0, 'purchase_date' => '2021-03-01',
        'duration_years' => 5, 'is_dedicated' => true, 'is_second_hand' => false,
    ]);

    Income::create([
        'property_id' => $property->id, 'income_date' => '2024-07-15',
        'amount' => 52000, 'tva_rate' => 0, 'platform_fee' => 1900,
        'tourist_tax' => 300, 'source' => Income::SOURCE_AIRBNB,
        'reservation_ref' => 'HMABCD1234', 'guest_name' => 'Dupont',
    ]);

    Expense::create([
        'property_id' => $property->id, 'expense_date' => '2024-03-15',
        'amount' => 123456, 'tva_rate' => 0, 'category' => Expense::CATEGORY_PROPERTY_TAX,
        'description' => 'Taxe foncière 2024', 'is_dedicated' => true,
    ]);
}

beforeEach(function () {
    $this->archive = app(DossierArchive::class);
    $this->user = User::factory()->create(['email' => 'source@example.test']);
    $this->property = archiveProperty($this->user);
    fillDossier($this->property);
});

it('produces an identical document on export → import → export', function () {
    $first = $this->archive->export($this->user);

    $target = User::factory()->create(['email' => 'cible@example.test']);
    $this->archive->import($target, $first, allowForeignOwner: true);

    $second = $this->archive->export($target);

    // L'horodatage et le propriétaire changent par construction : tout le reste, non.
    unset($first['exported_at'], $first['owner'], $second['exported_at'], $second['owner']);

    expect($second)->toEqual($first);
});

it('carries the reprise columns through the round trip', function () {
    $target = User::factory()->create(['email' => 'cible@example.test']);
    $this->archive->import($target, $this->archive->export($this->user), allowForeignOwner: true);

    $roof = PropertyComponent::withoutGlobalScopes()
        ->whereIn('property_id', $target->properties()->withoutGlobalScopes()->pluck('id'))
        ->where('name', 'Toiture')->first();

    $work = PropertyWork::withoutGlobalScopes()
        ->whereIn('property_id', $target->properties()->withoutGlobalScopes()->pluck('id'))
        ->first();

    expect($roof->depreciation_start_date->format('Y-m-d'))->toBe('2022-07-01')
        ->and($roof->cerfa_category)->toBe(PropertyComponent::CERFA_CATEGORY_FITTINGS)
        ->and((int) $roof->opening_accumulated_depreciation)->toBe(123400)
        // La dotation manuelle survit : la relecture ne doit pas la recalculer.
        ->and($work->depreciation_source)->toBe(PropertyWork::DEPRECIATION_SOURCE_MANUAL)
        ->and((int) $work->annual_depreciation)->toBe(53211)
        ->and((int) $work->opening_accumulated_depreciation)->toBe(106422)
        // L'année que couvre le cumul repris doit voyager avec lui : sans elle, le rejeu
        // recompte depuis le début du plan les années que le cumul contient déjà.
        ->and($roof->opening_accumulated_year)->toBe(2023)
        ->and($work->opening_accumulated_year)->toBe(2023);
});

it('stamps a schema version on every archive', function () {
    expect($this->archive->export($this->user)['schema_version'])
        ->toBe(DossierArchive::SCHEMA_VERSION);
});

it('refuses an archive produced by a newer version instead of reading it partially', function () {
    $payload = $this->archive->export($this->user);
    $payload['schema_version'] = DossierArchive::SCHEMA_VERSION + 1;

    expect(fn () => $this->archive->import($this->user, $payload))
        ->toThrow(RuntimeException::class, 'Mettez OpenLMNP à jour');

    expect(Property::withoutGlobalScopes()->count())->toBe(1);
});

it('refuses an archive without a version number', function () {
    expect(fn () => $this->archive->import($this->user, ['properties' => []]))
        ->toThrow(RuntimeException::class, 'aucun numéro de version');
});

it('refuses to import someone else archive unless it is explicit', function () {
    $payload = $this->archive->export($this->user);
    $other = User::factory()->create(['email' => 'autre@example.test']);

    expect(fn () => $this->archive->import($other, $payload))
        ->toThrow(RuntimeException::class, 'appartient à source@example.test');

    // Rien n'a été écrit sur le compte de destination.
    expect($other->properties()->withoutGlobalScopes()->count())->toBe(0);

    // Avec --force, l'import passe.
    $this->archive->import($other, $payload, allowForeignOwner: true);
    expect($other->properties()->withoutGlobalScopes()->count())->toBe(1);
});

it('reads an archive written by an older version that lacked a column', function () {
    $payload = $this->archive->export($this->user);
    unset($payload['properties'][0]['acquisition_fees_treatment']);

    $target = User::factory()->create(['email' => 'cible@example.test']);
    $this->archive->import($target, $payload, allowForeignOwner: true);

    $imported = Property::withoutGlobalScopes()->where('user_id', $target->id)->first();

    // La colonne retombe sur le défaut de la base, et l'import ne casse pas.
    expect($imported->emitsSeparateAcquisitionFeeLine())->toBeTrue();
});

it('carries residence_situation, tourism_classification and a dedicated loan through the round trip', function () {
    $this->property->update([
        'residence_situation' => Property::RESIDENCE_INDEPENDENT_UNIT,
        'tourism_classification' => Property::CLASSIFICATION_CLASSIFIED,
    ]);

    Loan::create([
        'property_id' => $this->property->id,
        'bank_name' => 'Banque du studio',
        'amount' => 5000000,
        'annual_rate' => 1.8,
        'duration_months' => 180,
        'start_date' => '2022-06-01',
        'monthly_payment' => 0,
        'insurance_monthly' => 0,
        'is_dedicated' => true,
    ]);

    $target = User::factory()->create(['email' => 'cible@example.test']);
    $this->archive->import($target, $this->archive->export($this->user), allowForeignOwner: true);

    $imported = Property::withoutGlobalScopes()->where('user_id', $target->id)->first();
    $importedLoan = Loan::withoutGlobalScopes()->where('property_id', $imported->id)->first();

    expect($imported->residence_situation)->toBe(Property::RESIDENCE_INDEPENDENT_UNIT)
        ->and($imported->tourism_classification)->toBe(Property::CLASSIFICATION_CLASSIFIED)
        ->and($importedLoan->is_dedicated)->toBeTrue();
});

it('never mixes two users data in one archive', function () {
    $other = User::factory()->create(['email' => 'voisin@example.test']);
    fillDossier(archiveProperty($other, 'Bien du voisin'));

    $payload = $this->archive->export($this->user);

    expect($payload['properties'])->toHaveCount(1)
        ->and($payload['properties'][0]['name'])->toBe('Bien archive');
});

it('leaves nothing behind when the import fails midway', function () {
    $payload = $this->archive->export($this->user);
    // Une seconde propriété dont une valeur fera échouer l'écriture (colonne NOT NULL).
    $payload['properties'][] = ['name' => null] + $payload['properties'][0];
    $payload['properties'][1]['name'] = null;

    $target = User::factory()->create(['email' => 'cible@example.test']);

    try {
        $this->archive->import($target, $payload, allowForeignOwner: true);
    } catch (\Throwable) {
        // attendu
    }

    // Le premier bien ne doit pas subsister seul : la transaction a tout annulé.
    expect($target->properties()->withoutGlobalScopes()->count())->toBe(0);
});

// -----------------------------------------------------------------------------
// Les deux commandes
// -----------------------------------------------------------------------------

it('exports and re-imports a dossier through the artisan commands', function () {
    $path = sys_get_temp_dir() . '/olmnp-dossier-' . uniqid() . '.json';

    $this->artisan("openlmnp:export-dossier source@example.test --output={$path}")
        ->assertExitCode(0);

    expect(file_exists($path))->toBeTrue();

    $payload = json_decode((string) file_get_contents($path), true);
    expect($payload['schema_version'])->toBe(DossierArchive::SCHEMA_VERSION);

    User::factory()->create(['email' => 'cible@example.test']);

    $this->artisan("openlmnp:import-dossier cible@example.test {$path} --force")
        ->assertExitCode(0);

    expect(Property::withoutGlobalScopes()->where('name', 'Bien archive')->count())->toBe(2);
});

it('checks an archive without writing anything in dry-run', function () {
    $path = sys_get_temp_dir() . '/olmnp-dossier-' . uniqid() . '.json';
    $this->artisan("openlmnp:export-dossier source@example.test --output={$path}")->assertExitCode(0);

    User::factory()->create(['email' => 'cible@example.test']);

    $this->artisan("openlmnp:import-dossier cible@example.test {$path} --dry-run")
        ->expectsOutputToContain('Archive lisible')
        ->assertExitCode(0);

    expect(Property::withoutGlobalScopes()->count())->toBe(1);
});

it('fails cleanly on an unknown account or a missing file', function () {
    $this->artisan('openlmnp:export-dossier inconnu@example.test')->assertExitCode(1);
    $this->artisan('openlmnp:import-dossier source@example.test /tmp/nexiste-pas.json')->assertExitCode(1);
});

// === Justificatifs : la dette de la racine d'avant Laravel 11 ===
//
// `--documents` copie les pièces à côté du JSON. Laravel 11 ayant déplacé la racine du
// disque `local` de `storage/app` vers `storage/app/private`, un justificatif déposé
// AVANT cette montée de version est invisible au disque courant : l'export les sautait un
// par un, en silence, tout en annonçant le nombre de fichiers copiés. Exporter son dossier
// pour changer d'instance est le pire moment pour découvrir qu'il en manque.

it('copies the documents that sit at the pre-Laravel-11 root as well', function () {
    $storageRoot = sys_get_temp_dir() . '/olmnp-archive-docs-' . Str::random(12);
    File::makeDirectory($storageRoot . '/app/private', 0755, true);

    $this->app->useStoragePath($storageRoot);
    config(['filesystems.disks.local.root' => $storageRoot . '/app/private']);
    Storage::forgetDisk('local');

    $expense = Expense::withoutGlobalScopes()->where('property_id', $this->property->id)->firstOrFail();

    $current = "documents/{$this->user->id}/expenses/recente.pdf";
    $legacy  = "documents/{$this->user->id}/expenses/ancienne.pdf";

    Storage::disk('local')->put($current, 'pièce récente');
    DocumentStorage::legacyDisk()->put($legacy, 'pièce héritée');

    foreach ([$current, $legacy] as $index => $path) {
        $expense->documents()->create([
            'label' => 'Facture ' . $index,
            'file_path' => $path,
            'sort_order' => $index,
        ]);
    }

    // Le socle du test : l'une des deux pièces est bien INVISIBLE au disque courant.
    expect(Storage::disk('local')->exists($legacy))->toBeFalse()
        ->and(DocumentStorage::isLegacyOnly($legacy))->toBeTrue();

    // ⚠️ Répertoire d'export DÉDIÉ, et vidé d'abord. `--documents` écrit dans
    // `dirname(--output)/documents` : viser `/tmp` directement ferait porter l'assertion
    // sur les fichiers laissés par l'exécution précédente. Ce test passait des deux côtés
    // avant qu'on s'en aperçoive.
    $exportDir = sys_get_temp_dir() . '/olmnp-export-' . Str::random(12);
    File::deleteDirectory($exportDir);
    File::makeDirectory($exportDir, 0755, true);

    $output = $exportDir . '/dossier.json';

    $this->artisan("openlmnp:export-dossier source@example.test --output={$output} --documents")
        ->assertExitCode(0);

    $names = array_map('basename', glob($exportDir . '/documents/*') ?: []);

    expect($names)->toContain('recente.pdf')
        // La pièce restée à l'ancienne racine : sans repli, elle était sautée en silence.
        ->and($names)->toContain('ancienne.pdf');

    File::deleteDirectory($exportDir);
    File::deleteDirectory($storageRoot);
});

/**
 * Le tableau d'amortissement d'un emprunt n'était pas recréé à l'import : un dossier importé
 * n'avait plus aucune échéance, donc ni intérêts (294) ni assurance (242), et sa liasse
 * surévaluait le résultat sans que rien ne le signale (dossier réel rejoué le 2026-10-29).
 */
function archiveLoan(Property $property, array $overrides = []): Loan
{
    $loan = Loan::create(array_merge([
        'property_id' => $property->id, 'bank_name' => 'Banque', 'amount' => 12345678,
        'annual_rate' => 1.65, 'duration_months' => 240, 'start_date' => '2021-04-01',
        'monthly_payment' => 0, 'insurance_monthly' => 2345, 'is_dedicated' => true,
    ], $overrides));
    app(\App\Services\LoanService::class)->generateSchedule($loan, true);

    return $loan;
}

function importedLoanFor(User $target): Loan
{
    $property = Property::withoutGlobalScopes()->where('user_id', $target->id)->first();

    return Loan::withoutGlobalScopes()->where('property_id', $property->id)->first();
}

it('rebuilds a computed loan schedule on import, so the interest survives', function () {
    $source = archiveLoan($this->property);

    $target = User::factory()->create(['email' => 'cible@example.test']);
    $this->archive->import($target, $this->archive->export($this->user), allowForeignOwner: true);
    $loan = importedLoanFor($target);

    $interest = fn (Loan $l) => \App\Models\LoanPayment::withoutGlobalScopes()->where('loan_id', $l->id)
        ->whereYear('payment_date', 2025)->sum('interest_amount');

    expect($loan->payments()->withoutGlobalScopes()->count())->toBe(240)
        ->and((int) $interest($loan))->toBeGreaterThan(0)
        ->and((int) $interest($loan))->toBe((int) $interest($source));
});

it('carries a schedule imported from the bank as is, instead of recomputing it', function () {
    $source = archiveLoan($this->property);
    $source->payments()->withoutGlobalScopes()->delete();
    $source->forceFill(['schedule_source' => Loan::SCHEDULE_IMPORTED])->save();
    foreach ([1 => 41111, 2 => 40999] as $month => $interest) {
        \App\Models\LoanPayment::forceCreate([
            'loan_id' => $source->id, 'payment_date' => "2021-0{$month}-15", 'month_number' => $month,
            'capital_amount' => 33333, 'interest_amount' => $interest, 'insurance_amount' => 2345,
            'remaining_capital' => 12345678 - 33333 * $month,
        ]);
    }

    $target = User::factory()->create(['email' => 'cible@example.test']);
    $this->archive->import($target, $this->archive->export($this->user), allowForeignOwner: true);
    $loan = importedLoanFor($target);

    expect($loan->hasImportedSchedule())->toBeTrue()
        ->and($loan->payments()->withoutGlobalScopes()->orderBy('month_number')->pluck('interest_amount')->all())->toBe([41111, 40999]);
});

it('still reads a format 1 archive and computes its loan schedule', function () {
    archiveLoan($this->property);
    $payload = $this->archive->export($this->user);
    $payload['schema_version'] = 1;
    unset($payload['properties'][0]['loans'][0]['schedule_source']);

    $target = User::factory()->create(['email' => 'cible@example.test']);
    $this->archive->import($target, $payload, allowForeignOwner: true);

    expect(importedLoanFor($target)->payments()->withoutGlobalScopes()->count())->toBe(240);
});

/**
 * Lot 2 des frais d'emprunt : méthode d'étalement par emprunt et remboursement anticipé
 * (format 5). Même exigence que pour les colonnes du format 4 : un dossier qui en portait
 * perdrait silencieusement ces deux faits via une version qui ne lirait que le format 4.
 */
it('carries fees_spread_method and the early repayment columns through the round trip', function () {
    $loan = archiveLoan($this->property, [
        'fees_amount' => 150000,
        'fees_paid_on' => '2021-04-01',
        'fees_spread_method' => Loan::FEES_METHOD_INTEREST,
        'early_repayment_date' => '2024-01-01',
        'early_repayment_amount' => 500000,
    ]);

    $target = User::factory()->create(['email' => 'cible@example.test']);
    $this->archive->import($target, $this->archive->export($this->user), allowForeignOwner: true);

    $imported = importedLoanFor($target);

    expect($imported->fees_spread_method)->toBe(Loan::FEES_METHOD_INTEREST)
        ->and($imported->early_repayment_date->format('Y-m-d'))->toBe('2024-01-01')
        ->and((int) $imported->early_repayment_amount)->toBe(500000)
        // Les colonnes de frais du lot 1 voyagent toujours.
        ->and((int) $imported->fees_amount)->toBe((int) $loan->fees_amount);
});

/**
 * Issue #31 (format 8) : la date de 1re échéance voyage, et le tableau recalculé à l'import
 * garde les intérêts de la 1re période brisée.
 */
it('carries first_payment_date through the round trip and rebuilds the broken first period', function () {
    $source = archiveLoan($this->property, ['first_payment_date' => '2021-05-20']);

    $target = User::factory()->create(['email' => 'cible@example.test']);
    $this->archive->import($target, $this->archive->export($this->user), allowForeignOwner: true);

    $imported = importedLoanFor($target);
    $first = fn (Loan $l) => \App\Models\LoanPayment::withoutGlobalScopes()->where('loan_id', $l->id)
        ->orderBy('month_number')->first();

    expect($imported->first_payment_date->format('Y-m-d'))->toBe('2021-05-20')
        ->and($first($imported)->payment_date->format('Y-m-d'))->toBe('2021-05-20')
        ->and((int) $first($imported)->interest_amount)->toBe((int) $first($source)->interest_amount);
});

it('reads a format 4 archive that lacks the method and early repayment columns, defaulting to linear', function () {
    archiveLoan($this->property, ['fees_amount' => 90000, 'fees_paid_on' => '2021-04-01']);
    $payload = $this->archive->export($this->user);
    $payload['schema_version'] = 4;
    unset(
        $payload['properties'][0]['loans'][0]['fees_spread_method'],
        $payload['properties'][0]['loans'][0]['early_repayment_date'],
        $payload['properties'][0]['loans'][0]['early_repayment_amount'],
    );

    $target = User::factory()->create(['email' => 'cible@example.test']);
    $this->archive->import($target, $payload, allowForeignOwner: true);

    $imported = importedLoanFor($target);

    expect($imported->fees_spread_method)->toBe(Loan::FEES_METHOD_LINEAR)
        ->and($imported->early_repayment_date)->toBeNull()
        ->and($imported->early_repayment_amount)->toBeNull()
        ->and((int) $imported->fees_amount)->toBe(90000);
});

/**
 * Baux (format 6) : un bail voyage avec ses loyers, et chaque loyer retrouve le sien à
 * l'import. Une version qui ne lirait que le format 5 perdrait les baux en silence.
 */
it('stamps the archive with schema version 11', function () {
    expect(DossierArchive::SCHEMA_VERSION)->toBe(11)
        ->and($this->archive->export($this->user)['schema_version'])->toBe(11);
});

/** Un bail d'un an et ses douze loyers, dont le premier encaissé quatre jours après l'échéance. */
function archiveLease(Property $property): Lease
{
    $lease = Lease::create([
        'property_id'    => $property->id,
        'tenant_name'    => 'Camille Martin',
        'start_date'     => '2025-01-01',
        'end_date'       => '2025-12-31',
        'rent_amount'    => 65000,
        'charges_amount' => 5000,
        'charges_mode'   => Lease::CHARGES_PROVISIONS,
        'due_day'        => 5,
        'notes'          => 'Bail meublé, un an',
    ]);

    app(LeaseRentService::class)->generate($lease, 2025);

    Income::withoutGlobalScopes()->where('lease_id', $lease->id)->orderBy('income_date')->first()
        ->forceFill(['paid_date' => '2025-01-09'])->save();

    return $lease;
}

/** @return \Illuminate\Support\Collection<int, int> */
function archivedPropertyIds(User $user)
{
    return Property::withoutGlobalScopes()->where('user_id', $user->id)->pluck('id');
}

it('carries a lease and the link to its rents through the round trip', function () {
    archiveLease($this->property);
    $first = $this->archive->export($this->user);

    $target = User::factory()->create(['email' => 'cible@example.test']);
    $counts = $this->archive->import($target, $first, allowForeignOwner: true);
    $second = $this->archive->export($target);

    unset($first['exported_at'], $first['owner'], $second['exported_at'], $second['owner']);

    // Les loyers doivent pointer vers le bail RECRÉÉ, pas vers l'identifiant d'origine.
    $lease = Lease::withoutGlobalScopes()->whereIn('property_id', archivedPropertyIds($target))->sole();
    $rents = Income::withoutGlobalScopes()->where('lease_id', $lease->id)->orderBy('income_date')->get();

    expect($second)->toEqual($first)
        ->and($counts['leases'])->toBe(1)
        ->and($rents)->toHaveCount(12)
        ->and($rents->first()->paid_date->toDateString())->toBe('2025-01-09')
        ->and($rents->first()->charges_amount)->toBe(5000);
});

it('still reads a format 5 archive, which knew neither leases nor charges', function () {
    $payload = $this->archive->export($this->user);
    $payload['schema_version'] = 5;
    unset($payload['properties'][0]['leases']);

    foreach ($payload['properties'][0]['incomes'] as $i => $income) {
        unset($payload['properties'][0]['incomes'][$i]['lease_index'],
            $payload['properties'][0]['incomes'][$i]['charges_amount'],
            $payload['properties'][0]['incomes'][$i]['paid_date']);
    }

    $target = User::factory()->create(['email' => 'cible@example.test']);
    $counts = $this->archive->import($target, $payload, allowForeignOwner: true);
    $income = Income::withoutGlobalScopes()->whereIn('property_id', archivedPropertyIds($target))->sole();

    expect($counts['leases'])->toBe(0)
        ->and($income->lease_id)->toBeNull()
        ->and($income->charges_amount)->toBe(0)
        ->and($income->paid_date)->toBeNull();
});

it('refuses a rent that points to a lease the archive does not carry, and writes nothing', function () {
    archiveLease($this->property);
    $payload = $this->archive->export($this->user);
    $payload['properties'][0]['leases'] = [];

    $target = User::factory()->create(['email' => 'cible@example.test']);

    expect(fn () => $this->archive->import($target, $payload, allowForeignOwner: true))
        ->toThrow(RuntimeException::class, 'désigne le bail n° 0');

    expect(archivedPropertyIds($target))->toBeEmpty();
});
