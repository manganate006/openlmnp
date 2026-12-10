<?php

use App\Livewire\DemoUpsellPrompt;
use App\Models\User;
use App\Support\DemoUpsell;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

/*
 * Proposition d'abonnement au moment clé du bac à sable (OP #2985).
 *
 * Ce qui compte ici, dans l'ordre : qu'elle ne s'adresse JAMAIS à un abonné, à un compte
 * ordinaire, au compte de démonstration fixe ni à une instance auto-hébergée ; puis qu'elle
 * ne s'ouvre qu'une fois, sur un déclencheur connu, et qu'elle se mesure.
 */

beforeEach(function () {
    config()->set('demo.enabled', true);
    config()->set('demo.links.pricing', 'https://example.test/tarifs');
    config()->set('feedback.links.pro', '');
    config()->set('demo.upsell.triggers', 'cerfa_generated,fiscal_year_closed,teledeclaration_generated,fec_exported');
    config()->set('demo.upsell.min_actions', 3);
    config()->set('feedback.actions', 'property_added,projection_used,simulator_used,cerfa_generated');
});

function upsellSandbox(array $attrs = []): User
{
    $user = User::factory()->create(array_merge([
        'is_demo' => true,
        'demo_expires_at' => Carbon::now()->addHours(20),
    ], $attrs));

    test()->actingAs($user);

    return $user;
}

it('opens on a key moment for a sandbox, once, and measures it', function () {
    $user = upsellSandbox();

    Livewire::test(DemoUpsellPrompt::class)
        ->assertSet('eligible', true)
        ->call('open', 'cerfa_generated')
        ->assertSet('step', 'open')
        ->assertSee('Votre liasse 2031 est prête')
        ->assertSee('https://example.test/tarifs', false)
        ->assertSee("event: 'demo_upsell_click'", false)
        ->assertDispatched('analytics', ['event' => 'demo_upsell_prompted', 'demo_trigger' => 'cerfa_generated']);

    expect($user->fresh()->demo_upsell_prompted_at)->not->toBeNull();

    // Une fois par bac à sable : la page suivante ne monte plus rien.
    Livewire::test(DemoUpsellPrompt::class)
        ->assertSet('eligible', false)
        ->assertDontSee('<style>', false)
        ->call('open', 'fec_exported')
        ->assertSet('step', 'idle')
        ->assertNotDispatched('analytics');
});

it('never addresses an ordinary account, a subscriber or a promoted sandbox', function () {
    // Abonné du cloud : compte ordinaire, `is_demo` faux. Un bac à sable promu en vrai
    // compte est dans le même cas (le provisioning remet `is_demo` à faux).
    $this->actingAs(User::factory()->create(['is_demo' => false, 'demo_promoted_at' => now()]));

    Livewire::test(DemoUpsellPrompt::class)
        ->assertSet('eligible', false)
        ->assertDontSee('<style>', false)
        ->call('open', 'cerfa_generated')
        ->assertSet('step', 'idle')
        ->assertNotDispatched('analytics');
});

it('never addresses the fixed public demo account', function () {
    // Partagé par tous ceux qui en connaissent les identifiants : « une fois » s'y épuiserait
    // pour tout le monde au premier passage.
    $this->actingAs(User::factory()->create(['is_demo' => false, 'email' => config('demo.email')]));

    expect(DemoUpsell::for(auth()->user())->shouldOffer())->toBeFalse();
});

it('does not exist on a self-hosted instance', function () {
    $user = User::factory()->create(['is_demo' => true]);

    // Hors mode démonstration : le hook ne monte même pas le composant.
    config()->set('demo.enabled', false);
    expect(DemoUpsell::for($user)->shouldOffer())->toBeFalse();
    $this->actingAs($user)->get('/')->assertDontSee('du-floating', false);

    // En démonstration mais sans page de tarifs renseignée (défaut du dépôt public).
    config()->set('demo.enabled', true);
    config()->set('demo.links.pricing', '');
    config()->set('feedback.links.pro', '');
    expect(DemoUpsell::for($user)->shouldOffer())->toBeFalse();
});

it('falls back on the pricing link already set for the feedback prompt', function () {
    config()->set('demo.links.pricing', '');
    config()->set('feedback.links.pro', 'https://example.test/tarifs-avis');

    expect(DemoUpsell::pricingUrl())->toBe('https://example.test/tarifs-avis')
        ->and(DemoUpsell::for(User::factory()->create(['is_demo' => true]))->shouldOffer())->toBeTrue();
});

it('refuses a trigger it does not know', function () {
    // Le navigateur ne fait que réclamer : un nom inventé n'ouvre rien et ne consomme pas
    // la proposition, ce qui garde aussi la dimension GA4 à un ensemble fermé de valeurs.
    $user = upsellSandbox();

    Livewire::test(DemoUpsellPrompt::class)
        ->call('open', 'n_importe_quoi')
        ->assertSet('step', 'idle')
        ->assertNotDispatched('analytics');

    expect($user->fresh()->demo_upsell_prompted_at)->toBeNull();
});

it('accepts the action-count fallback only when it is enabled', function () {
    upsellSandbox();

    Livewire::test(DemoUpsellPrompt::class)
        ->call('open', 'actions')
        ->assertSet('step', 'open')
        ->assertSee('Vous avez vu l\'essentiel')
        ->assertDispatched('analytics', ['event' => 'demo_upsell_prompted', 'demo_trigger' => 'actions']);

    config()->set('demo.upsell.min_actions', 0);
    expect(DemoUpsell::isKnownTrigger('actions'))->toBeFalse();
});

it('opens on a key moment that arrived through a redirect', function () {
    // La clôture d'exercice est suivie d'une redirection : son événement part par la file
    // de session et n'atteint jamais l'écouteur `window` du navigateur.
    upsellSandbox();

    session()->flash('analytics', [['event' => 'login', 'method' => 'demo'], ['event' => 'fiscal_year_closed', 'fiscal_year' => 2025]]);

    Livewire::test(DemoUpsellPrompt::class)
        ->assertSet('queuedTrigger', 'fiscal_year_closed')
        ->call('open', 'fiscal_year_closed')
        ->assertSee('Votre exercice est clôturé');
});

it('closes without measuring anything more', function () {
    upsellSandbox();

    Livewire::test(DemoUpsellPrompt::class)
        ->call('open', 'teledeclaration_generated')
        ->call('dismiss')
        ->assertSet('step', 'idle')
        ->assertDontSee('du-floating', false);
});
