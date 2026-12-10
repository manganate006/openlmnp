<?php

use App\Filament\Pages\EditProfile;
use App\Models\User;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Auth\Pages\Login;
use Filament\Facades\Filament;
use Filament\Schemas\Components\Component;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

// Double authentification (OP #1180) : Filament 5 la fournit nativement
// (Filament\Auth\MultiFactor\App\AppAuthentication), enregistrée sur le panel par
// AdminPanelProvider::multiFactorAuthentication(..., isRequired: false) — optionnelle,
// jamais imposée. Ce fichier verrouille : le contrat côté modèle (stockage, chiffrement),
// la visibilité du bloc de gestion sur /profile (masqué pour un compte démo ou un
// dossier lié), et le parcours de connexion réel (défi, code valide/invalide, code de
// récupération à usage unique).

// === MODÈLE ===

it('stores the TOTP secret encrypted at rest, hidden from attributesToArray', function () {
    $user = User::factory()->create();

    $user->saveAppAuthenticationSecret('SECRETBASE32KEY');

    expect($user->fresh()->getAppAuthenticationSecret())->toBe('SECRETBASE32KEY')
        ->and($user->attributesToArray())->not->toHaveKey('app_authentication_secret');

    // Chiffrée au repos : la valeur brute en base ne doit jamais être le secret en clair
    // (même garantie que `ai_api_key`, cf. App\Models\User::casts()).
    $raw = \DB::table('users')->where('id', $user->id)->value('app_authentication_secret');
    expect($raw)->not->toBe('SECRETBASE32KEY');
});

it('clears the secret when disabling app authentication', function () {
    $user = User::factory()->create();
    $user->saveAppAuthenticationSecret('SECRETBASE32KEY');

    $user->saveAppAuthenticationSecret(null);

    expect($user->fresh()->getAppAuthenticationSecret())->toBeNull();
});

it('stores recovery codes already hashed, hidden from attributesToArray', function () {
    $user = User::factory()->create();

    $user->saveAppAuthenticationRecoveryCodes([Hash::make('abcde-12345'), Hash::make('fghij-67890')]);

    $stored = $user->fresh()->getAppAuthenticationRecoveryCodes();

    expect($stored)->toHaveCount(2)
        ->and($stored[0])->not->toBe('abcde-12345')
        ->and(Hash::check('abcde-12345', $stored[0]))->toBeTrue()
        ->and($user->attributesToArray())->not->toHaveKey('app_authentication_recovery_codes');
});

it('never writes app_authentication_secret or recovery codes through a mass-assigned update', function () {
    // Même garde que is_admin/is_linked_dossier : ces deux colonnes sont VOLONTAIREMENT
    // absentes de #[Fillable], posées uniquement par les méthodes du contrat.
    $user = User::factory()->create();

    $user->update(['app_authentication_secret' => 'INJECTED', 'app_authentication_recovery_codes' => ['x']]);

    expect($user->fresh()->getAppAuthenticationSecret())->toBeNull()
        ->and($user->fresh()->getAppAuthenticationRecoveryCodes())->toBeNull();
});

// === PANEL ===

it('registers app authentication as an optional multi-factor provider on the panel', function () {
    expect(Filament::hasMultiFactorAuthentication())->toBeTrue()
        ->and(Filament::getCurrentOrDefaultPanel()->isMultiFactorAuthenticationRequired())->toBeFalse();

    $providers = Filament::getMultiFactorAuthenticationProviders();

    expect($providers)->toHaveKey('app')
        ->and($providers['app'])->toBeInstanceOf(AppAuthentication::class)
        ->and($providers['app']->isRecoverable())->toBeTrue();
});

// === VISIBILITÉ SUR /profile ===

it('shows the multi-factor authentication management section to a regular user', function () {
    $user = User::factory()->create(['timezone' => 'Europe/Paris']);
    $this->actingAs($user);

    $component = Livewire::test(EditProfile::class)->instance()->getMultiFactorAuthenticationContentComponent();

    expect($component)->toBeInstanceOf(Component::class);

    $this->get(EditProfile::getUrl())->assertOk()->assertSee('Application d\'authentification');
});

it('hides the multi-factor authentication section from a sandbox demo account', function () {
    $user = User::factory()->create(['timezone' => 'Europe/Paris', 'is_demo' => true]);
    $this->actingAs($user);

    $component = Livewire::test(EditProfile::class)->instance()->getMultiFactorAuthenticationContentComponent();

    expect($component)->toBeNull();

    $this->get(EditProfile::getUrl())->assertOk()->assertDontSee('Application d\'authentification');
});

it('hides the multi-factor authentication section from the fixed public demo account', function () {
    config(['demo.email' => 'demo@openlmnp.fr']);
    $user = User::factory()->create(['timezone' => 'Europe/Paris', 'email' => 'demo@openlmnp.fr', 'is_demo' => false]);
    $this->actingAs($user);

    $component = Livewire::test(EditProfile::class)->instance()->getMultiFactorAuthenticationContentComponent();

    expect($component)->toBeNull();
});

it('hides the multi-factor authentication section from a linked dossier', function () {
    $principal = User::factory()->create(['timezone' => 'Europe/Paris']);
    $dossier = User::factory()->create(['timezone' => 'Europe/Paris']);
    $dossier->forceFill(['is_linked_dossier' => true])->save();

    $this->actingAs($dossier);

    $component = Livewire::test(EditProfile::class)->instance()->getMultiFactorAuthenticationContentComponent();

    expect($component)->toBeNull();
});

// === PARCOURS DE CONNEXION ===

it('lets a user without app authentication log in without any challenge', function () {
    $user = User::factory()->create(['password' => Hash::make('mot-de-passe-solide')]);

    Livewire::test(Login::class)
        ->fillForm(['email' => $user->email, 'password' => 'mot-de-passe-solide'])
        ->call('authenticate');

    $this->assertAuthenticatedAs($user);
});

it('challenges a user with app authentication enabled, and accepts a valid TOTP code', function () {
    $user = User::factory()->create(['password' => Hash::make('mot-de-passe-solide')]);

    $appAuthentication = app(AppAuthentication::class);
    $secret = $appAuthentication->generateSecret();
    $appAuthentication->saveSecret($user, $secret);

    $livewire = Livewire::test(Login::class)
        ->fillForm(['email' => $user->email, 'password' => 'mot-de-passe-solide'])
        ->call('authenticate');

    // Le mot de passe seul ne connecte pas : le défi s'affiche, personne n'est authentifié.
    $this->assertGuest();
    expect($livewire->get('userUndertakingMultiFactorAuthentication'))->not->toBeNull();

    $code = $appAuthentication->getCurrentCode($user, $secret);

    // La schéma du défi a déjà pour statePath « data.multiFactor » (Login::
    // defaultMultiFactorChallengeForm()) : fillForm() le préfixe tout seul, l'état
    // passé ici démarre donc directement au fournisseur (« app »), pas à « multiFactor ».
    $livewire
        ->fillForm(['app' => ['code' => $code]], 'multiFactorChallengeForm')
        ->call('authenticate');

    $this->assertAuthenticatedAs($user);
});

it('rejects an invalid TOTP code and keeps the user logged out', function () {
    $user = User::factory()->create(['password' => Hash::make('mot-de-passe-solide')]);

    $appAuthentication = app(AppAuthentication::class);
    $appAuthentication->saveSecret($user, $appAuthentication->generateSecret());

    $livewire = Livewire::test(Login::class)
        ->fillForm(['email' => $user->email, 'password' => 'mot-de-passe-solide'])
        ->call('authenticate');

    $livewire
        ->fillForm(['app' => ['code' => '000000']], 'multiFactorChallengeForm')
        ->call('authenticate')
        ->assertHasFormErrors([], 'multiFactorChallengeForm');

    $this->assertGuest();
});

it('accepts a one-time recovery code and consumes it', function () {
    $user = User::factory()->create(['password' => Hash::make('mot-de-passe-solide')]);

    $appAuthentication = app(AppAuthentication::class)->recoverable();
    $appAuthentication->saveSecret($user, $appAuthentication->generateSecret());
    $codes = $appAuthentication->generateRecoveryCodes();
    $appAuthentication->saveRecoveryCodes($user, $codes);

    $livewire = Livewire::test(Login::class)
        ->fillForm(['email' => $user->email, 'password' => 'mot-de-passe-solide'])
        ->call('authenticate');

    $livewire
        ->fillForm(['app' => ['useRecoveryCode' => true, 'recoveryCode' => $codes[0]]], 'multiFactorChallengeForm')
        ->call('authenticate');

    $this->assertAuthenticatedAs($user);

    // Usage unique (RFC 6238, verifyRecoveryCode() retire le code consommé) : un second
    // essai avec le même code échoue.
    auth()->logout();

    $livewire = Livewire::test(Login::class)
        ->fillForm(['email' => $user->email, 'password' => 'mot-de-passe-solide'])
        ->call('authenticate');

    $livewire
        ->fillForm(['app' => ['useRecoveryCode' => true, 'recoveryCode' => $codes[0]]], 'multiFactorChallengeForm')
        ->call('authenticate')
        ->assertHasFormErrors([], 'multiFactorChallengeForm');

    $this->assertGuest();
});
