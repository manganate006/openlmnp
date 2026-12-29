<x-filament-widgets::widget>
    @php
        $lines = static::summary();
        $euros = fn (int $cents) => number_format($cents / 100, 2, ',', ' ') . ' €';
    @endphp

    <div data-testid="airbnb-net-import-notice" style="padding:1rem 1.25rem;border-radius:0.75rem;background:var(--olmnp-warning-bg);border:1px solid var(--olmnp-warning-border);color:var(--olmnp-warning-fg);font-size:0.875rem;">
        <div style="display:flex;align-items:flex-start;gap:0.75rem;">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" style="width:1.25rem;height:1.25rem;flex-shrink:0;margin-top:0.1rem;"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.007v.008H12v-.008Z" /></svg>
            <div style="flex:1;">
                <p style="font-weight:600;margin:0 0 0.35rem;">Des recettes Airbnb ont été importées sans leur commission</p>
                <p style="margin:0 0 0.75rem;">
                    Jusqu'à la version 2.7.0, l'import de l'historique des transactions Airbnb enregistrait
                    le montant versé par Airbnb, commission déjà retirée, à la place du montant brut.
                    Comme la commission est aussi enregistrée à part, elle était déduite deux fois et le
                    résultat de l'exercice était trop bas. La correction ajoute la commission à chaque
                    recette concernée, puis recalcule les exercices en brouillon.
                </p>

                @foreach ($lines as $line)
                    <div style="display:flex;flex-wrap:wrap;align-items:center;gap:0.75rem;padding:0.6rem 0;border-top:1px solid var(--olmnp-warning-border);">
                        <div style="flex:1;min-width:16rem;">
                            <strong>{{ $line['year'] }}</strong> :
                            {{ $line['count'] }} {{ $line['count'] > 1 ? 'recettes concernées' : 'recette concernée' }},
                            {{ $euros($line['before']) }} enregistrés au lieu de {{ $euros($line['after']) }}
                            @if ($line['closed'])
                                <br>
                                <span>
                                    Cet exercice est clôturé, rien n'y est modifié. Pour le corriger, rouvrez-le depuis
                                    <a href="{{ $this->fiscalYearsUrl() }}" style="text-decoration:underline;">Exercices fiscaux</a>,
                                    puis revenez ici. Si sa déclaration est déjà déposée, une déclaration rectificative
                                    peut être nécessaire.
                                </span>
                            @endif
                        </div>
                        @unless ($line['closed'])
                            <x-filament::button
                                size="sm"
                                color="warning"
                                wire:click="correct({{ $line['year'] }})"
                                wire:confirm="Les {{ $line['count'] }} recette(s) Airbnb de {{ $line['year'] }} passeront de {{ $euros($line['before']) }} à {{ $euros($line['after']) }}, commission ajoutée. Les exercices en brouillon seront recalculés. Continuer ?"
                                wire:loading.attr="disabled"
                            >
                                Corriger {{ $line['year'] }}
                            </x-filament::button>
                        @endunless
                    </div>
                @endforeach
            </div>
        </div>
    </div>
</x-filament-widgets::widget>
