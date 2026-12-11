<?php

use App\Models\Expense;
use App\Models\FiscalYear;
use App\Models\Income;
use App\Models\Property;
use App\Models\User;

const SIGNALS_TOKEN = 'test-provision-token-0123456789abcdef';

function signalsHeaders(): array
{
    return ['Authorization' => 'Bearer '.SIGNALS_TOKEN];
}

function signalsProperty(User $user): Property
{
    return Property::create([
        'user_id' => $user->id,
        'name' => 'Studio Test',
        'address' => '1 rue du Test',
        'city' => 'Lyon',
        'postal_code' => '69003',
        'type' => 'apartment',
        'total_area' => 45,
        'rented_area' => 45,
        'acquisition_date' => '2022-01-01',
        'acquisition_price' => 20000000,
        'land_percentage' => 15,
        'rental_start_date' => '2022-03-01',
        'rental_type' => 'seasonal',
        'is_primary_residence' => false,
    ]);
}

beforeEach(function () {
    config(['services.provisioning.token' => SIGNALS_TOKEN]);
});

// === La garantie qui compte : invisible en auto-hébergement ===

it('does not exist at all when no provisioning token is configured', function () {
    // C'est LA garantie du chantier : une instance auto-hébergée ne doit voir
    // aucune trace de la mécanique commerciale du cloud.
    config(['services.provisioning.token' => null]);

    $this->getJson('/api/admin/lifecycle-signals?emails[]=a@b.com')
        ->assertNotFound();
});

it('refuses an invalid token', function () {
    $this->getJson('/api/admin/lifecycle-signals?emails[]=a@b.com', [
        'Authorization' => 'Bearer wrong-token',
    ])->assertUnauthorized();
});

it('refuses a request without any token', function () {
    $this->getJson('/api/admin/lifecycle-signals?emails[]=a@b.com')
        ->assertUnauthorized();
});

// === Contenu des signaux ===

it('reports a brand new account as being at step zero', function () {
    $user = User::factory()->create(['email' => 'nouveau@example.com']);

    $response = $this->getJson('/api/admin/lifecycle-signals?emails[]=nouveau@example.com', signalsHeaders())
        ->assertOk();

    $signal = $response->json('signals.0');
    expect($signal['email'])->toBe('nouveau@example.com')
        ->and($signal['onboarding_step'])->toBe(0)
        ->and($signal['properties_count'])->toBe(0)
        ->and($signal['closed_fiscal_years'])->toBe(0)
        ->and($signal['has_tax_return'])->toBeFalse()
        ->and($signal['last_entry_at'])->toBeNull()
        ->and($signal['suspended'])->toBeFalse();
});

it('counts the first step once a property exists', function () {
    $user = User::factory()->create(['email' => 'demarre@example.com']);
    signalsProperty($user);

    $signal = $this->getJson('/api/admin/lifecycle-signals?emails[]=demarre@example.com', signalsHeaders())
        ->assertOk()->json('signals.0');

    expect($signal['onboarding_step'])->toBe(1)
        ->and($signal['properties_count'])->toBe(1)
        ->and($signal['rental_types'])->toBe(['seasonal']);
});

it('detects a CSV import through the reservation reference', function () {
    $user = User::factory()->create(['email' => 'importe@example.com']);
    $property = signalsProperty($user);

    Income::create([
        'property_id' => $property->id,
        'income_date' => '2025-06-15',
        'amount' => 50000,
        'source' => 'airbnb',
        'reservation_ref' => 'HMABC123',
        'description' => 'Réservation',
    ]);

    $signal = $this->getJson('/api/admin/lifecycle-signals?emails[]=importe@example.com&year=2025', signalsHeaders())
        ->assertOk()->json('signals.0');

    expect($signal['import_used'])->toBeTrue()
        ->and($signal['platforms'])->toContain('airbnb')
        // Le signal d'activité d'un logiciel de compta, c'est la saisie.
        ->and($signal['last_entry_at'])->not->toBeNull();
});

it('reports a closed fiscal year without its tax return', function () {
    $user = User::factory()->create(['email' => 'cloture@example.com']);

    FiscalYear::create([
        'user_id' => $user->id,
        'year' => 2025,
        'status' => FiscalYear::STATUS_CLOSED,
    ]);

    $signal = $this->getJson('/api/admin/lifecycle-signals?emails[]=cloture@example.com&year=2025', signalsHeaders())
        ->assertOk()->json('signals.0');

    // C'est exactement le déclencheur du scénario A5.
    expect($signal['closed_fiscal_years'])->toBe(1)
        ->and($signal['has_tax_return'])->toBeFalse()
        ->and($signal['has_fec'])->toBeFalse();
});

// === Liasse de l'exercice de travail (OP 2987) ===

it('dit si la liasse de l exercice demande est generee, pas celle d un autre', function () {
    $user = User::factory()->create(['email' => 'liasse@example.com']);

    // Liasse générée pour 2024 seulement ; 2025 clôturé sans liasse.
    FiscalYear::create([
        'user_id' => $user->id,
        'year' => 2024,
        'status' => FiscalYear::STATUS_CLOSED,
        'tax_return_generated_at' => '2025-04-20 10:00:00',
    ]);
    FiscalYear::create([
        'user_id' => $user->id,
        'year' => 2025,
        'status' => FiscalYear::STATUS_CLOSED,
    ]);

    $pour = fn (int $year) => $this->getJson(
        "/api/admin/lifecycle-signals?emails[]=liasse@example.com&year={$year}",
        signalsHeaders(),
    )->assertOk()->json('signals.0');

    // `has_tax_return` vaut pour n'importe quel exercice : vrai dans les deux cas.
    expect($pour(2025)['has_tax_return'])->toBeTrue()
        ->and($pour(2025)['tax_return_current_year'])->toBeFalse()
        ->and($pour(2024)['tax_return_current_year'])->toBeTrue();
});

it('suit par defaut l exercice N-1, celui qu on declare au printemps', function () {
    $this->travelTo('2027-04-10 09:00:00');
    $user = User::factory()->create(['email' => 'printemps@example.com']);

    FiscalYear::create([
        'user_id' => $user->id,
        'year' => 2026,
        'status' => FiscalYear::STATUS_CLOSED,
        'tax_return_generated_at' => '2027-04-02 10:00:00',
    ]);

    $response = $this->getJson('/api/admin/lifecycle-signals?emails[]=printemps@example.com', signalsHeaders())
        ->assertOk();

    expect($response->json('year'))->toBe(2026)
        ->and($response->json('signals.0.tax_return_current_year'))->toBeTrue();
});

it('repond faux quand l exercice demande n existe pas', function () {
    User::factory()->create(['email' => 'sans-exercice@example.com']);

    $signal = $this->getJson('/api/admin/lifecycle-signals?emails[]=sans-exercice@example.com&year=2025', signalsHeaders())
        ->assertOk()->json('signals.0');

    // Booléen strict, jamais null : la vitrine lit `null` comme « app pas à jour ».
    expect($signal['tax_return_current_year'])->toBeFalse();
});

// === Exclusions ===

it('never reports demo accounts', function () {
    User::factory()->create(['email' => 'demo-xyz@demo.local', 'is_demo' => true]);

    $this->getJson('/api/admin/lifecycle-signals?emails[]=demo-xyz@demo.local', signalsHeaders())
        ->assertOk()
        ->assertJsonCount(0, 'signals');
});

it('never reports the fixed demo account', function () {
    config(['demo.email' => 'demo@openlmnp.fr']);
    // Ce compte-là porte is_demo = false, ses identifiants étant publiés :
    // l'exclure par le seul drapeau ne suffirait pas.
    User::factory()->create(['email' => 'demo@openlmnp.fr', 'is_demo' => false]);

    $this->getJson('/api/admin/lifecycle-signals?emails[]=demo@openlmnp.fr', signalsHeaders())
        ->assertOk()
        ->assertJsonCount(0, 'signals');
});

it('never reports a member account (lot « dossiers membre »)', function () {
    // Un compte membre n'est ni un prospect ni un abonné : les scénarios de cycle
    // de vie lui parleraient d'une activité (biens, exercices...) qu'il ne peut
    // PAS avoir — voir App\Enums\AccountKind::Member.
    User::factory()->create([
        'email' => 'membre-signal@example.com',
        'account_kind' => \App\Enums\AccountKind::Member,
    ]);

    $this->getJson('/api/admin/lifecycle-signals?emails[]=membre-signal@example.com', signalsHeaders())
        ->assertOk()
        ->assertJsonCount(0, 'signals');
});

it('does not leak users that were not asked for', function () {
    User::factory()->create(['email' => 'demande@example.com']);
    User::factory()->create(['email' => 'pas-demande@example.com']);

    $response = $this->getJson('/api/admin/lifecycle-signals?emails[]=demande@example.com', signalsHeaders())
        ->assertOk();

    expect($response->json('signals'))->toHaveCount(1)
        ->and($response->json('signals.0.email'))->toBe('demande@example.com');
});

it('never exposes an amount or a fiscal figure', function () {
    $user = User::factory()->create(['email' => 'confidentiel@example.com']);
    $property = signalsProperty($user);
    Income::create([
        'property_id' => $property->id,
        'income_date' => '2025-06-15',
        'amount' => 123456,
        'source' => 'direct',
        'description' => 'Loyer',
    ]);
    FiscalYear::create([
        'user_id' => $user->id, 'year' => 2025,
        'status' => FiscalYear::STATUS_CLOSED, 'fiscal_result' => 987654,
    ]);

    $body = $this->getJson('/api/admin/lifecycle-signals?emails[]=confidentiel@example.com&year=2025', signalsHeaders())
        ->assertOk()->getContent();

    // Ce qui part vers un prestataire d'emailing ne doit rien dire du patrimoine.
    expect($body)->not->toContain('123456')
        ->and($body)->not->toContain('987654')
        ->and($body)->not->toContain('fiscal_result')
        ->and($body)->not->toContain('acquisition_price');
});

it('rejects a request without any email', function () {
    $this->getJson('/api/admin/lifecycle-signals', signalsHeaders())
        ->assertUnprocessable();
});

it('expose les trois signaux ajoutes pour le sequenceur', function () {
    // Ils debloquent des scenarios qui attendaient faute de donnee : relance
    // interets d'emprunt, anteriorite manquante, charges incompletes.
    $user = User::factory()->create(['email' => 'signaux@example.com']);
    signalsProperty($user)->update(['rental_start_date' => '2024-07-01']);

    $signal = $this->getJson('/api/admin/lifecycle-signals?emails[]=signaux@example.com&year=2025', signalsHeaders())
        ->assertOk()->json('signals.0');

    expect($signal)->toHaveKeys(['has_loan', 'first_rental_start', 'expense_categories_missing'])
        ->and($signal['has_loan'])->toBeFalse()
        ->and($signal['first_rental_start'])->toContain('2024-07-01')
        // Aucune charge saisie : toutes les categories manquent.
        ->and($signal['expense_categories_missing'])->not->toBeEmpty();
});

it('compte les dossiers lies actifs du compte, lot 4', function () {
    $user = User::factory()->create(['email' => 'indivisaire@example.com']);

    $dossier = \App\Models\LinkedDossier::create([
        'public_id' => (string) \Illuminate\Support\Str::ulid(),
        'user_id' => User::factory()->create(['is_linked_dossier' => true])->id,
        'owner_id' => $user->id,
        'kind' => 'indivision',
        'siren' => '100000009',
    ]);

    $signal = $this->getJson('/api/admin/lifecycle-signals?emails[]=indivisaire@example.com', signalsHeaders())
        ->assertOk()->json('signals.0');

    expect($signal['linked_dossiers'])->toBe(1);

    // Un dossier archivé ne compte plus — même règle que `DossierQuota::used()`.
    $dossier->update(['archived_at' => now()]);

    $signal = $this->getJson('/api/admin/lifecycle-signals?emails[]=indivisaire@example.com', signalsHeaders())
        ->assertOk()->json('signals.0');

    expect($signal['linked_dossiers'])->toBe(0);
});

it('exclut les categories REELLEMENT saisies, sur la bonne colonne de date', function () {
    // ⚠️ Le test voisin n'exerce que le cas « aucune charge saisie », où toutes les
    // categories manquent — il passait donc AUSSI avec la faute qu'il etait cense couvrir :
    // `whereYear('date')` au lieu de `whereYear('expense_date')`.
    //
    // SQLite ne leve aucune erreur sur une colonne inconnue entre guillemets, il la traite
    // comme un litteral texte : la requete rendait zero ligne, en silence. Toutes les
    // categories etaient donc declarees absentes, pour tout le monde, et le scenario
    // « charges incompletes » de la vitrine se serait declenche a chaque fois.
    //
    // Ce test-ci est le seul qui fasse la difference : il faut des charges PRESENTES.
    $user = User::factory()->create(['email' => 'charges@example.com']);
    $property = signalsProperty($user);

    Expense::create([
        'property_id' => $property->id, 'expense_date' => '2025-03-10',
        'amount' => 120000, 'category' => 'property_tax', 'description' => 'Taxe fonciere',
    ]);

    // Hors exercice : elle ne doit PAS compter comme presente en 2025.
    Expense::create([
        'property_id' => $property->id, 'expense_date' => '2024-03-10',
        'amount' => 90000, 'category' => 'insurance', 'description' => 'Assurance 2024',
    ]);

    // Charge d'un AUTRE utilisateur, sur la bonne annee et une categorie encore manquante.
    // Sans elle, retirer le filtre `whereIn('property_id')` ne casserait aucun test : avec un
    // seul dossier en base, filtrer ou non donne le meme resultat. Le signal fuiterait d'un
    // client vers un autre sans que rien ne le voie.
    $voisin = User::factory()->create(['email' => 'voisin@example.com']);
    Expense::create([
        'property_id' => signalsProperty($voisin)->id, 'expense_date' => '2025-05-20',
        'amount' => 50000, 'category' => 'insurance', 'description' => 'Assurance du voisin',
    ]);

    $manquantes = $this->getJson('/api/admin/lifecycle-signals?emails[]=charges@example.com&year=2025', signalsHeaders())
        ->assertOk()->json('signals.0.expense_categories_missing');

    expect($manquantes)->not->toContain('property_tax')   // saisie en 2025 → presente
        // Saisie en 2024 par lui, et en 2025 par QUELQU'UN D'AUTRE : manquante dans les deux cas.
        ->and($manquantes)->toContain('insurance')
        ->and($manquantes)->not->toBeEmpty();
});

it('ne renvoie jamais un montant dans les categories manquantes', function () {
    // Garde-fou sur la limite que s'impose l'endpoint : des libelles, jamais
    // un chiffre du dossier.
    $user = User::factory()->create(['email' => 'limites@example.com']);
    signalsProperty($user);

    $signal = $this->getJson('/api/admin/lifecycle-signals?emails[]=limites@example.com&year=2025', signalsHeaders())
        ->assertOk()->json('signals.0');

    foreach ($signal['expense_categories_missing'] as $categorie) {
        expect($categorie)->toBeString()
            ->and($categorie)->not->toMatch('/[0-9]/');
    }
});

it('donne aussi les categories manquantes en libelles francais, pour les e-mails (OP 1145)', function () {
    // Le signal ne portait que les CODES (`property_tax`, `insurance`…), et l'e-mail a7 les
    // affichait tels quels : « Catégories sans aucune ligne cette année : property_tax, … ».
    // Les codes restent (les regles de la vitrine les lisent), les libelles s'y ajoutent.
    $user = User::factory()->create(['email' => 'libelles@example.com']);
    $property = signalsProperty($user);
    Expense::create([
        'property_id' => $property->id, 'expense_date' => '2025-03-10',
        'amount' => 120000, 'category' => 'property_tax', 'description' => 'Taxe fonciere',
    ]);

    $signal = $this->getJson('/api/admin/lifecycle-signals?emails[]=libelles@example.com&year=2025', signalsHeaders())
        ->assertOk()->json('signals.0');

    $codes = $signal['expense_categories_missing'];
    $labels = $signal['expense_categories_missing_labels'];

    expect($codes)->toContain('insurance')->and($codes)->not->toContain('property_tax')
        // Un libelle par code, dans le meme ordre.
        ->and($labels)->toHaveCount(count($codes))
        ->and($labels[array_search('insurance', $codes, true)])->toBe('Assurance')
        ->and($labels)->toContain('Énergie (élec, gaz, eau)')
        ->and($labels)->not->toContain('Taxe foncière');

    foreach ($labels as $label) {
        // Ni code anglais, ni emoji d'interface, ni chiffre.
        expect($label)->not->toBeIn(array_keys(Expense::categoryLabels()))
            ->and($label)->toMatch('/^\p{Lu}/u')
            ->and($label)->not->toMatch('/[0-9]/');
    }

    // Toutes les categories ont un libelle : un code ajoute sans libelle retomberait sur
    // lui-meme et repartirait en anglais dans l'e-mail.
    $tous = $this->getJson('/api/admin/lifecycle-signals?emails[]=libelles@example.com&year=2030', signalsHeaders())
        ->assertOk()->json('signals.0.expense_categories_missing_labels');
    expect($tous)->toHaveCount(count(Expense::categoryLabels()))
        ->and(array_intersect($tous, array_keys(Expense::categoryLabels())))->toBe([]);
});
