<?php

namespace App\Livewire;

use App\Support\DemoUpsell;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

/**
 * Proposition d'abonnement faite au bac à sable au moment clé (OP #2985).
 *
 * La démo fait la vente : au 01/12/2026, tous les achats mesurés par GA4 étaient passés par
 * elle. Mais le bac à sable ne proposait l'offre qu'à l'approche de son effacement
 * ({@see DemoExpiryPrompt}), c'est-à-dire des heures après le moment où le visiteur vient de
 * voir le logiciel faire ce qu'il cherchait. Ce composant comble ce creux : il se montre
 * juste après une liasse générée, un exercice clôturé, une déclaration préparée ou un FEC
 * exporté, ou après quelques actions à défaut. Une seule fois par bac à sable.
 *
 * Monté globalement par un render hook `panels::body.end`, comme {@see FeedbackPrompt}. Le
 * composant rend un conteneur INERTE : c'est le navigateur qui entend les événements
 * `analytics` émis par les écrans et réclame l'ouverture ; le serveur revalide le
 * déclencheur ({@see DemoUpsell::isKnownTrigger()}) et l'éligibilité avant d'ouvrir.
 *
 * Toute la règle de qui la voit vit dans {@see DemoUpsell}.
 */
class DemoUpsellPrompt extends Component
{
    /** « idle » | « open » */
    public string $step = 'idle';

    public bool $eligible = false;

    /** Déclencheur qui a ouvert la proposition, repris dans la mesure. */
    public string $trigger = '';

    /** Moment clé arrivé par une redirection, à ouvrir dès le chargement. */
    public ?string $queuedTrigger = null;

    public function mount(): void
    {
        $this->eligible = DemoUpsell::for(Auth::user())->shouldOffer();

        if ($this->eligible) {
            $this->queuedTrigger = DemoUpsell::queuedTrigger((array) session('analytics', []));
        }
    }

    /**
     * Le navigateur signale un moment clé (ou le seuil d'actions franchi).
     */
    public function open(string $trigger): void
    {
        if ($this->step !== 'idle' || ! DemoUpsell::isKnownTrigger($trigger)) {
            return;
        }

        $upsell = DemoUpsell::for(Auth::user());

        if (! $upsell->shouldOffer()) {
            $this->eligible = false;

            return;
        }

        $upsell->markPrompted();

        $this->trigger = $trigger;
        $this->step = 'open';

        // Payload en tableau positionnel : « event: » en argument nommé entrerait en
        // collision avec le paramètre $event de Livewire dispatch() (erreur fatale).
        $this->dispatch('analytics', [
            'event' => 'demo_upsell_prompted',
            'demo_trigger' => $trigger,
        ]);
    }

    public function dismiss(): void
    {
        $this->step = 'idle';
        $this->eligible = false;
    }

    public function render()
    {
        return view('livewire.demo-upsell-prompt', [
            'pricingUrl' => DemoUpsell::pricingUrl(),
            'triggers' => DemoUpsell::triggers(),
            'countedActions' => DemoUpsell::countedActions(),
            'minActions' => DemoUpsell::minActions(),
            'headline' => $this->headline(),
        ]);
    }

    /**
     * Titre de la carte, accordé à ce que le visiteur vient de faire. Les données du bac à
     * sable sont fictives : on parle de ce que le logiciel a produit, jamais d'un montant.
     */
    private function headline(): string
    {
        return match ($this->trigger) {
            'cerfa_generated' => 'Votre liasse 2031 est prête',
            'fiscal_year_closed' => 'Votre exercice est clôturé',
            'teledeclaration_generated' => 'Votre déclaration est préparée',
            'fec_exported' => 'Votre FEC est prêt',
            default => 'Vous avez vu l\'essentiel',
        };
    }
}
