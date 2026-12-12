<?php

namespace App\Livewire;

use App\Filament\Pages\WhatsNew;
use App\Models\User;
use App\Services\LocalChangelog;
use App\Services\UpdateService;
use App\Support\DossierContext;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Fenêtre « Quoi de neuf » affichée à la première connexion après une mise à jour (issue #30).
 *
 * Montée globalement par un render hook `panels::body.end`, comme `FeedbackPrompt`. Les
 * notes viennent UNIQUEMENT du `CHANGELOG.md` livré avec l'application : la fenêtre
 * fonctionne sur une instance sans accès à Internet.
 *
 * Mémoire : `users.last_seen_version`, posée sur le PRINCIPAL (une personne qui ouvre trois
 * dossiers liés ne doit pas lire trois fois la même fenêtre).
 *
 *  - `null` : jamais relevée. On l'initialise en silence sur la version installée ;
 *  - plus ancienne que la version installée : la fenêtre s'ouvre avec les notes publiques
 *    des versions intermédiaires (vue < v <= installée), et « Fermer » enregistre la
 *    version installée ;
 *  - version installée inconnue (`version.json` absent) : rien ;
 *  - aucune note locale pour cet intervalle : rien, mais la version est enregistrée, pour
 *    ne pas relire le fichier à chaque page.
 *
 * Jamais pour un compte de démonstration : son bac à sable a été créé sur la version en
 * cours, il n'a rien manqué.
 */
class WhatsNewPrompt extends Component
{
    #[Locked]
    public bool $open = false;

    /** Dernière version vue, au montage : borne basse (exclue) des notes affichées. */
    #[Locked]
    public string $fromVersion = '';

    /** Version installée : borne haute (incluse), et ce qu'enregistre « Fermer ». */
    #[Locked]
    public string $toVersion = '';

    public function mount(): void
    {
        $user = $this->principal();

        if ($user === null || $user->isDemo()) {
            return;
        }

        $service = new UpdateService();

        // Sans `version.json`, la version « 0.0.0 » n'a jamais été publiée : ni fenêtre ni
        // écriture, on ne saurait pas quoi comparer à la prochaine connexion.
        if (! isset($service->getVersionInfo()['version'])) {
            return;
        }

        $current = $service->getCurrentVersion();
        $seen = $user->last_seen_version;

        if ($seen === null || $seen === '') {
            $user->update(['last_seen_version' => $current]);

            return;
        }

        if (version_compare($seen, $current, '>=')) {
            // Retour à une version antérieure : on se recale, sans fenêtre, pour que la
            // prochaine mise à jour montre bien ce qui la sépare de CETTE version-ci.
            if ($seen !== $current) {
                $user->update(['last_seen_version' => $current]);
            }

            return;
        }

        if ((new LocalChangelog())->between($seen, $current) === []) {
            $user->update(['last_seen_version' => $current]);

            return;
        }

        $this->fromVersion = $seen;
        $this->toVersion = $current;
        $this->open = true;
    }

    /** « Fermer », touche Échap, clic hors de la fenêtre. */
    public function dismiss(): void
    {
        $this->markSeen();
        $this->open = false;
    }

    /** « Voir toutes les nouveautés » : vaut lecture, puis ouvre la page Nouveautés. */
    public function openWhatsNew(): void
    {
        $this->markSeen();
        $this->open = false;

        $this->redirect(WhatsNew::getUrl());
    }

    /**
     * Notes des versions intermédiaires, sans les sous-sections internes.
     *
     * Relues depuis le fichier à chaque rendu plutôt que stockées dans une propriété : le
     * texte n'a rien à faire dans l'état sérialisé du composant, qui fait l'aller-retour
     * avec le navigateur.
     *
     * @return list<array{version: string, name: string, published_at: ?string, changelog: string}>
     */
    public function releases(): array
    {
        if (! $this->open) {
            return [];
        }

        return (new LocalChangelog())->between($this->fromVersion, $this->toVersion);
    }

    /** Même rendu Markdown que la page Nouveautés : HTML brut retiré, liens douteux aussi. */
    public function renderNotes(?string $markdown): string
    {
        if ($markdown === null || trim($markdown) === '') {
            return '';
        }

        return Str::markdown($markdown, [
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
        ]);
    }

    public function render()
    {
        return view('livewire.whats-new-prompt');
    }

    private function markSeen(): void
    {
        if ($this->toVersion === '') {
            return;
        }

        $user = $this->principal();

        if ($user === null) {
            return;
        }

        // Ne jamais reculer : une autre session a pu enregistrer une version plus récente.
        if ($user->last_seen_version === null || version_compare($user->last_seen_version, $this->toVersion, '<')) {
            $user->update(['last_seen_version' => $this->toVersion]);
        }
    }

    private function principal(): ?User
    {
        return DossierContext::principal(Auth::user());
    }
}
