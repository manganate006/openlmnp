{{--
    Fenêtre « Quoi de neuf » à la première connexion après une mise à jour (issue #30).

    Notes lues dans le `CHANGELOG.md` livré avec l'application : rien ne sort sur le réseau.
    Plusieurs versions peuvent s'accumuler (une instance mise à jour rarement) : le corps
    défile, l'en-tête et les boutons restent visibles.

    ⚠️ Aucune classe Tailwind : le panel Filament ne sert que ses propres classes `fi-*`.
--}}
<div>
    @if ($open)
        @php($releases = $this->releases())
        <style>
            .wnp-overlay {
                position: fixed; inset: 0; z-index: 60;
                display: flex; align-items: center; justify-content: center; padding: 18px;
                background: color-mix(in oklab, var(--olmnp-code-bg) 68%, transparent);
            }
            .wnp-card {
                display: flex; flex-direction: column;
                width: 100%; max-width: 640px; max-height: min(86vh, 100%);
                border-radius: 16px; background: var(--olmnp-surface);
                border: 1px solid var(--olmnp-border);
                box-shadow: 0 22px 48px color-mix(in oklab, var(--olmnp-code-bg) 34%, transparent);
            }
            .wnp-card:focus { outline: none; }
            .wnp-head { padding: 20px 22px 14px; border-bottom: 1px solid var(--olmnp-border); }
            .wnp-head h2 { margin: 0 0 4px; font-size: 17px; font-weight: 700; color: var(--olmnp-fg-strong); }
            .wnp-lead { margin: 0; font-size: 13.5px; line-height: 1.55; color: var(--olmnp-fg-muted); }
            .wnp-body { flex: 1 1 auto; min-height: 0; overflow-y: auto; padding: 16px 22px; }
            .wnp-release { padding: 14px 16px; background: var(--olmnp-surface-muted); border-radius: 10px; margin-bottom: 12px; }
            .wnp-release:last-child { margin-bottom: 0; }
            .wnp-release-head { display: flex; align-items: baseline; gap: 8px; flex-wrap: wrap; }
            .wnp-release-version { margin: 0; font-size: 14px; font-weight: 700; color: var(--olmnp-fg-strong); }
            .wnp-release-date { font-size: 13px; color: var(--olmnp-fg-subtle); }
            .wnp-notes { margin-top: 8px; font-size: 13px; color: var(--olmnp-fg); }
            .wnp-notes h3, .wnp-notes h4 { font-size: 13px; font-weight: 700; color: var(--olmnp-fg-strong); margin: 12px 0 4px; }
            .wnp-notes h3:first-child, .wnp-notes h4:first-child { margin-top: 0; }
            .wnp-notes p { margin: 6px 0; line-height: 1.55; }
            .wnp-notes ul, .wnp-notes ol { margin: 6px 0 6px 18px; list-style: disc; }
            .wnp-notes ol { list-style: decimal; }
            .wnp-notes li { margin: 3px 0; line-height: 1.5; }
            .wnp-notes strong { font-weight: 700; color: var(--olmnp-fg-strong); }
            .wnp-notes em { font-style: italic; }
            .wnp-notes a { color: var(--olmnp-accent-accent); text-decoration: underline; }
            .wnp-notes code { font-family: monospace; font-size: 13px; padding: 1px 5px; border-radius: 4px; background: var(--olmnp-code-bg); color: var(--olmnp-code-fg); }
            .wnp-notes pre { padding: 10px 12px; border-radius: 8px; background: var(--olmnp-code-bg); color: var(--olmnp-code-fg); overflow-x: auto; margin: 8px 0; }
            .wnp-notes pre code { padding: 0; background: none; }
            .wnp-foot {
                display: flex; justify-content: flex-end; align-items: center; gap: 10px; flex-wrap: wrap;
                padding: 14px 22px; border-top: 1px solid var(--olmnp-border);
            }
            .wnp-link {
                font: inherit; font-size: 13.5px; font-weight: 600; cursor: pointer; padding: 9px 12px;
                background: none; border: none; color: var(--olmnp-success-accent); text-decoration: underline;
            }
            .wnp-close {
                display: inline-flex; align-items: center; justify-content: center;
                padding: 9px 18px; border-radius: 10px; border: none; cursor: pointer;
                font: inherit; font-size: 13.5px; font-weight: 600;
                background: var(--olmnp-success-solid); color: var(--olmnp-on-solid);
            }
            .wnp-close:hover { background: var(--olmnp-success-solid-hover); }
        </style>

        <div class="wnp-overlay"
             x-data
             x-on:keydown.escape.window="$wire.dismiss()"
             x-on:click.self="$wire.dismiss()">
            <div class="wnp-card"
                 role="dialog"
                 aria-modal="true"
                 aria-labelledby="wnp-title"
                 aria-describedby="wnp-lead"
                 tabindex="-1"
                 x-init="$nextTick(() => $refs.close.focus())"
                 x-on:keydown.tab="
                     const items = [...$el.querySelectorAll('a[href], button:not([disabled])')];
                     if (items.length === 0) return;
                     const first = items[0], last = items[items.length - 1];
                     if ($event.shiftKey && document.activeElement === first) { $event.preventDefault(); last.focus(); }
                     else if (! $event.shiftKey && document.activeElement === last) { $event.preventDefault(); first.focus(); }
                 ">
                <div class="wnp-head">
                    <h2 id="wnp-title">OpenLMNP a été mis à jour en v{{ $toVersion }}</h2>
                    <p class="wnp-lead" id="wnp-lead">
                        @if (count($releases) > 1)
                            Voici ce qui a changé depuis la v{{ $fromVersion }}, la dernière version que vous avez utilisée.
                        @else
                            Voici ce qui a changé dans cette version.
                        @endif
                    </p>
                </div>

                <div class="wnp-body" tabindex="0" aria-label="Notes de version">
                    @foreach ($releases as $release)
                        <section class="wnp-release">
                            <div class="wnp-release-head">
                                <h3 class="wnp-release-version">v{{ $release['version'] }}</h3>
                                @if ($release['published_at'])
                                    <span class="wnp-release-date">{{ \Carbon\Carbon::parse($release['published_at'])->format('d/m/Y') }}</span>
                                @endif
                            </div>
                            @if ($release['changelog'] !== '')
                                <div class="wnp-notes">{!! $this->renderNotes($release['changelog']) !!}</div>
                            @endif
                        </section>
                    @endforeach
                </div>

                <div class="wnp-foot">
                    <a class="wnp-link" href="{{ \App\Filament\Pages\WhatsNew::getUrl() }}" wire:click.prevent="openWhatsNew">Voir toutes les nouveautés</a>
                    <button type="button" class="wnp-close" x-ref="close" wire:click="dismiss">Fermer</button>
                </div>
            </div>
        </div>
    @endif
</div>
