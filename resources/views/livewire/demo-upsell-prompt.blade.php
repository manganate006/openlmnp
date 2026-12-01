{{--
    Proposition d'abonnement au moment clé du bac à sable (OP #2985).

    INERTE tant que le navigateur ne l'ouvre pas : il écoute les événements `analytics` que
    les écrans émettent déjà (`dispatch('analytics', …)`), le même pont que le relais GTM et
    que l'invitation à donner son avis. Aucune dépendance à GTM : identique sans traceur.

    ⚠️ Aucun utilitaire Tailwind ici : le panel Filament ne sert que les classes `fi-*`.
    Toute la mise en forme passe par ce `<style>` scopé et les jetons `--olmnp-*`.
--}}
<div>
    @if ($eligible || $step !== 'idle')
        <div
            @if ($step === 'idle')
                x-data="{
                    opened: false,
                    actions: 0,
                    triggers: @js($triggers),
                    counted: @js($countedActions),
                    minActions: @js($minActions),
                    queued: @js($queuedTrigger),

                    init() {
                        // Compteur dans sessionStorage : le panel recharge à chaque
                        // navigation, un compteur par page n'atteindrait jamais le seuil.
                        this.actions = this.restore();

                        window.addEventListener('analytics', (event) => {
                            let payload = event.detail || {};
                            if (Array.isArray(payload)) { payload = payload[0] || {}; }
                            const name = payload.event || '';

                            if (this.triggers.includes(name)) {
                                this.request(name);
                                return;
                            }

                            if (this.minActions > 0 && this.counted.includes(name)) {
                                this.actions++;
                                this.persist(this.actions);
                                if (this.actions >= this.minActions) { this.request('actions'); }
                            }
                        });

                        // Moment clé arrivé par une redirection (clôture d'exercice) : il a
                        // été mis en file dans la session et n'est jamais passé par l'écouteur.
                        if (this.queued) { this.request(this.queued); }
                    },

                    request(trigger) {
                        if (this.opened) return;
                        this.opened = true;
                        // Laisse d'abord partir le téléchargement de la liasse ou du FEC.
                        setTimeout(() => $wire.open(trigger), 800);
                    },

                    restore() {
                        try { return parseInt(window.sessionStorage.getItem('olmnp_du_actions') || '0', 10) || 0; }
                        catch (e) { return 0; }
                    },
                    persist(value) {
                        try { window.sessionStorage.setItem('olmnp_du_actions', String(value)); } catch (e) {}
                    },
                }"
            @endif
        >
            @if ($step === 'open')
                <div class="du-floating" wire:key="du-open">
                    <div class="du-card" role="dialog" aria-labelledby="du-title"
                         @keydown.escape.window="$wire.dismiss()">
                        <div class="du-head">
                            <p class="du-title" id="du-title">{{ $headline }}</p>
                            <button type="button" class="du-close" wire:click="dismiss" aria-label="Fermer">&times;</button>
                        </div>
                        <p class="du-text">
                            Ce bac à sable et ses données d'exemple seront effacés. Pour tenir la
                            comptabilité de votre propre location meublée, sans rien installer,
                            passez à l'offre en ligne&nbsp;: hébergée, sauvegardée et mise à jour pour vous.
                        </p>
                        <div class="du-actions">
                            <a class="du-cta" href="{{ $pricingUrl }}" target="_blank" rel="noopener"
                               x-on:click="$dispatch('analytics', { event: 'demo_upsell_click', demo_trigger: @js($trigger) })">
                                Voir les tarifs
                            </a>
                            <button type="button" class="du-later" wire:click="dismiss">Continuer la démonstration</button>
                        </div>
                        <p class="du-note">
                            OpenLMNP reste un logiciel libre&nbsp;: vous pouvez aussi l'installer chez vous, gratuitement.
                        </p>
                    </div>
                </div>
            @endif
        </div>

        <style>
            /*
                Carte flottante en bas, CENTRÉE : le coin bas droit est déjà pris par la
                pastille du compte à rebours et le bouton d'aide, le coin bas gauche par le
                sélecteur de mode de navigation de la barre latérale.
                L'ombre dérive de `--olmnp-code-bg`, seul jeton foncé dans les DEUX thèmes.
            */
            .du-floating {
                position: fixed;
                left: 50%;
                bottom: 1.5rem;
                z-index: 55;
                width: 26rem;
                max-width: calc(100vw - 2rem);
                transform: translateX(-50%);
            }

            .du-card {
                background: var(--olmnp-surface);
                border: 1px solid var(--olmnp-accent-border);
                border-radius: 1rem;
                padding: 1.25rem;
                box-shadow: 0 10px 30px color-mix(in oklab, var(--olmnp-code-bg) 25%, transparent);
                animation: du-in 0.25s ease-out;
            }

            @keyframes du-in {
                from { opacity: 0; transform: translateY(0.75rem); }
                to { opacity: 1; transform: translateY(0); }
            }

            @media (prefers-reduced-motion: reduce) {
                .du-card { animation: none; }
            }

            .du-head {
                display: flex;
                align-items: flex-start;
                justify-content: space-between;
                gap: 0.75rem;
            }

            .du-title {
                margin: 0;
                font-size: 1rem;
                font-weight: 600;
                color: var(--olmnp-fg-strong);
            }

            .du-close {
                border: 0;
                background: transparent;
                font-size: 1.25rem;
                line-height: 1;
                cursor: pointer;
                color: var(--olmnp-fg-muted);
            }

            .du-text {
                margin: 0.5rem 0 0;
                font-size: 0.875rem;
                line-height: 1.45;
                color: var(--olmnp-fg);
            }

            .du-actions {
                display: flex;
                flex-wrap: wrap;
                align-items: center;
                gap: 0.5rem 1rem;
                margin-top: 1rem;
            }

            .du-cta {
                display: inline-block;
                padding: 0.5rem 1rem;
                border-radius: 0.5rem;
                font-size: 0.875rem;
                font-weight: 600;
                text-decoration: none;
                background: var(--olmnp-accent-solid);
                color: var(--olmnp-on-solid);
            }

            .du-cta:hover {
                background: var(--olmnp-accent-solid-hover);
            }

            .du-later {
                border: 0;
                background: transparent;
                padding: 0;
                font-size: 0.875rem;
                cursor: pointer;
                color: var(--olmnp-fg-muted);
                text-decoration: underline;
            }

            .du-note {
                margin: 0.75rem 0 0;
                font-size: 0.75rem;
                color: var(--olmnp-fg-subtle);
            }
        </style>
    @endif
</div>
