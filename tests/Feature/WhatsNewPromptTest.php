<?php

// Fenêtre « Quoi de neuf » à la première connexion après une mise à jour (issue #30) : les
// notes viennent du CHANGELOG.md livré avec l'application, sans réseau. Mémoire par
// `users.last_seen_version`, distincte de la carte « Nouveauté » de la page Nouveautés.

use App\Filament\Pages\WhatsNew;
use App\Livewire\WhatsNewPrompt;
use App\Models\User;
use App\Services\LocalChangelog;
use App\Services\UpdateService;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

function promptUser(array $attributes = []): User
{
    $user = User::factory()->create();
    $user->forceFill(['is_admin' => false] + $attributes)->save();

    return $user->refresh();
}

/**
 * Versions publiées jusqu'à l'installée, de la plus récente à la plus ancienne, lues dans le
 * vrai fichier : le test ne se périme pas à chaque release.
 *
 * @return list<string>
 */
function shippedVersions(): array
{
    $current = (new UpdateService())->getCurrentVersion();

    return array_values(array_filter(
        array_column((new LocalChangelog())->releases(), 'version'),
        fn (string $v) => version_compare($v, $current, '<=') && ! str_contains($v, '-'),
    ));
}

it('initialises a first-time user silently, without opening the window', function () {
    $user = promptUser(['last_seen_version' => null]);
    $this->actingAs($user);

    Livewire::test(WhatsNewPrompt::class)
        ->assertSet('open', false)
        ->assertDontSee('a été mis à jour');

    // Un nouveau compte n'a rien « manqué » : la prochaine mise à jour, elle, s'affichera.
    expect($user->fresh()->last_seen_version)->toBe((new UpdateService())->getCurrentVersion());
});

it('stays closed for a user already on the installed version', function () {
    $this->actingAs(promptUser(['last_seen_version' => (new UpdateService())->getCurrentVersion()]));

    Livewire::test(WhatsNewPrompt::class)->assertSet('open', false);
});

it('opens with the notes of every version released since the last one seen', function () {
    [$current, $previous, $seen] = shippedVersions();
    $this->actingAs(promptUser(['last_seen_version' => $seen]));

    $component = Livewire::test(WhatsNewPrompt::class)
        ->assertSet('open', true)
        ->assertSee('OpenLMNP a été mis à jour en v'.$current)
        ->assertSee('role="dialog"', escape: false)
        ->assertSee('aria-modal="true"', escape: false)
        ->assertSee('Voir toutes les nouveautés')
        ->assertSee('Fermer');

    expect(array_column($component->instance()->releases(), 'version'))->toBe([$current, $previous]);
});

it('shows the public notes only, rendered as html', function () {
    [, $previous] = shippedVersions();
    $this->actingAs(promptUser(['last_seen_version' => $previous]));

    $html = Livewire::test(WhatsNewPrompt::class)->html();

    expect($html)->toContain('<li>')
        ->and($html)->not->toContain('### ')
        ->and($html)->not->toMatch('/<h[34]>(Interne|Technique)<\/h[34]>/');
});

it('stops showing once closed, and remembers the installed version', function () {
    [, , $seen] = shippedVersions();
    $user = promptUser(['last_seen_version' => $seen]);
    $this->actingAs($user);

    Livewire::test(WhatsNewPrompt::class)
        ->call('dismiss')
        ->assertSet('open', false)
        ->assertDontSee('a été mis à jour');

    expect($user->fresh()->last_seen_version)->toBe((new UpdateService())->getCurrentVersion());

    Livewire::test(WhatsNewPrompt::class)->assertSet('open', false);
});

it('marks the notes as read when the user opens the whats-new page from the window', function () {
    [, , $seen] = shippedVersions();
    $user = promptUser(['last_seen_version' => $seen]);
    $this->actingAs($user);

    Livewire::test(WhatsNewPrompt::class)
        ->call('openWhatsNew')
        ->assertRedirect(WhatsNew::getUrl());

    expect($user->fresh()->last_seen_version)->toBe((new UpdateService())->getCurrentVersion());
});

it('never shows the window to a demo account', function () {
    [, , $seen] = shippedVersions();

    $this->actingAs(promptUser(['is_demo' => true, 'last_seen_version' => $seen]));
    Livewire::test(WhatsNewPrompt::class)->assertSet('open', false);

    // Le compte de démonstration fixe porte `is_demo = false` : il se reconnaît à son e-mail.
    config(['demo.email' => 'demo-fixe@example.test']);
    $this->actingAs(promptUser(['email' => 'demo-fixe@example.test', 'last_seen_version' => $seen]));
    Livewire::test(WhatsNewPrompt::class)->assertSet('open', false);
});

it('realigns silently after a downgrade', function () {
    $user = promptUser(['last_seen_version' => '999.0.0']);
    $this->actingAs($user);

    Livewire::test(WhatsNewPrompt::class)->assertSet('open', false);

    expect($user->fresh()->last_seen_version)->toBe((new UpdateService())->getCurrentVersion());
});

it('never reaches the network', function () {
    Http::fake();
    [, , $seen] = shippedVersions();
    $this->actingAs(promptUser(['last_seen_version' => $seen]));

    Livewire::test(WhatsNewPrompt::class)->assertSet('open', true);

    Http::assertNothingSent();
});

it('is mounted on every panel page', function () {
    [, , $seen] = shippedVersions();
    $this->actingAs(promptUser(['last_seen_version' => $seen]));

    $this->get(WhatsNew::getUrl())
        ->assertOk()
        ->assertSee('OpenLMNP a été mis à jour en v'.(new UpdateService())->getCurrentVersion());
});
