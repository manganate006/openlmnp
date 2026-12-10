<?php

namespace App\Support;

use App\Models\User;

/**
 * Proposition d'abonnement faite à un bac à sable de démonstration, au moment où il vient
 * d'aboutir à quelque chose (liasse générée, exercice clos, déclaration préparée), ou après
 * quelques actions à défaut.
 *
 * Toute la règle vit ici, testable sans monter d'interface ; le composant
 * {@see \App\Livewire\DemoUpsellPrompt} ne fait que l'appliquer.
 *
 * Qui la voit : UNIQUEMENT un bac à sable (`is_demo = true`).
 * - Jamais un abonné ni un compte ordinaire : `is_demo` est faux, y compris pour un bac à
 *   sable promu en vrai compte (le provisioning remet `is_demo` à faux à la promotion).
 * - Jamais le compte de démonstration FIXE (`demo.email`, `is_demo = false`) : partagé par
 *   tous ceux qui en connaissent les identifiants, une proposition « une fois par bac à
 *   sable » s'y épuiserait pour tout le monde au premier passage.
 * - Jamais une instance auto-hébergée : hors `DEMO_MODE` le composant n'est pas monté, et
 *   même en démonstration la proposition n'existe que si l'exploitant a renseigné une page
 *   de tarifs (`demo.links.pricing`, à défaut `feedback.links.pro`), vide par défaut.
 */
class DemoUpsell
{
    /** Déclencheur « après N actions », quand aucun moment clé n'est passé avant. */
    public const TRIGGER_ACTIONS = 'actions';

    private function __construct(private readonly ?User $user)
    {
    }

    public static function for(?User $user): self
    {
        return new self($user);
    }

    /**
     * Peut-on encore proposer l'abonnement à ce compte ?
     */
    public function shouldOffer(): bool
    {
        if (! config('demo.enabled') || ! $this->user) {
            return false;
        }

        if (! $this->user->is_demo) {
            return false;
        }

        if ($this->user->demo_upsell_prompted_at !== null) {
            return false;
        }

        return self::pricingUrl() !== '';
    }

    /**
     * Page des tarifs. Vide = la proposition n'existe pas.
     */
    public static function pricingUrl(): string
    {
        $url = trim((string) config('demo.links.pricing'));

        return $url !== '' ? $url : trim((string) config('feedback.links.pro'));
    }

    /**
     * Événements qui ouvrent la proposition d'eux-mêmes.
     *
     * @return list<string>
     */
    public static function triggers(): array
    {
        return self::csv((string) config('demo.upsell.triggers'));
    }

    /**
     * Actions produit comptées pour le déclencheur de repli : la liste de l'invitation à
     * donner son avis, pour ne pas tenir deux définitions de « une action ».
     *
     * @return list<string>
     */
    public static function countedActions(): array
    {
        return self::csv((string) config('feedback.actions'));
    }

    /** 0 = pas de déclencheur de repli, seuls les moments clés ouvrent la proposition. */
    public static function minActions(): int
    {
        return max(0, (int) config('demo.upsell.min_actions'));
    }

    /**
     * Le déclencheur annoncé par le navigateur est-il recevable ? Le serveur ne le croit
     * pas sur parole : il n'ouvre la proposition que pour un nom qu'il connaît, ce qui
     * garde aussi la dimension GA4 `demo_trigger` à un ensemble fermé de valeurs.
     */
    public static function isKnownTrigger(string $trigger): bool
    {
        if ($trigger === self::TRIGGER_ACTIONS) {
            return self::minActions() > 0;
        }

        return in_array($trigger, self::triggers(), true);
    }

    /**
     * Le moment clé arrivé par une redirection (clôture d'exercice) : l'événement a été mis
     * en file dans la session par `AppServiceProvider::queueAnalyticsEvent()` et n'atteint
     * jamais l'écouteur `window` du navigateur, qui ne voit que les `dispatch()` Livewire.
     *
     * @param  array<int, mixed>  $queued  contenu de `session('analytics')`
     */
    public static function queuedTrigger(array $queued): ?string
    {
        foreach ($queued as $event) {
            $name = is_array($event) ? (string) ($event['event'] ?? '') : '';

            if ($name !== '' && in_array($name, self::triggers(), true)) {
                return $name;
            }
        }

        return null;
    }

    public function markPrompted(): void
    {
        $this->user?->forceFill(['demo_upsell_prompted_at' => now()])->save();
    }

    /**
     * @return list<string>
     */
    private static function csv(string $value): array
    {
        return array_values(array_filter(array_map('trim', explode(',', $value)), fn (string $v) => $v !== ''));
    }
}
