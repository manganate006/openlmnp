<x-filament-panels::page>
    <style>
        .sim-card { background: var(--olmnp-surface); border-radius: 12px; padding: 24px; box-shadow: 0 1px 3px rgba(0,0,0,0.1); border: 1px solid var(--olmnp-border); margin-bottom: 16px; }
        .sim-grid { display: grid; gap: 16px; }
        .sim-grid-2 { grid-template-columns: repeat(2, 1fr); }
        .sim-grid-3 { grid-template-columns: repeat(3, 1fr); }
        .sim-label { font-size: 14px; color: var(--olmnp-fg-muted); margin-bottom: 4px; }
        .sim-value { font-size: 24px; font-weight: 700; color: var(--olmnp-fg-strong); }
        .sim-sub { font-size: 13px; margin-top: 4px; }
        .sim-card-amber { background: var(--olmnp-warning-bg); border-color: var(--olmnp-warning-border); }
        .sim-card-green { background: var(--olmnp-success-bg); border-color: var(--olmnp-success-border); }
        .sim-verdict { padding: 16px 20px; border-radius: 12px; display: flex; align-items: center; gap: 12px; margin: 16px 0; }
        .sim-verdict-green { background: var(--olmnp-success-bg-strong); border: 2px solid var(--olmnp-success-solid); }
        .sim-verdict-amber { background: var(--olmnp-warning-bg-strong); border: 2px solid var(--olmnp-warning-solid); }
        .sim-table { width: 100%; border-collapse: collapse; font-size: 14px; }
        .sim-table td, .sim-table th { padding: 8px 12px; border-bottom: 1px solid var(--olmnp-border); }
        .sim-table th { text-align: left; font-weight: 600; background: var(--olmnp-surface-muted); }
        .sim-table .text-right { text-align: right; font-family: monospace; }
        .sim-table .total { font-weight: 700; border-top: 2px solid var(--olmnp-border-strong); }
        .sim-table .subtotal { font-weight: 600; color: var(--olmnp-fg); }
        .sim-table .indent { padding-left: 24px; color: var(--olmnp-fg-muted); }
        .sim-table .positive { color: var(--olmnp-success-accent); }
        .sim-table .negative { color: var(--olmnp-danger-accent); }
        .sim-table .result { font-weight: 700; font-size: 15px; background: var(--olmnp-success-bg); }
        .sim-select { padding: 8px 12px; border-radius: 8px; border: 1px solid var(--olmnp-border-strong); width: 100%; font-size: 14px; }
        .sim-summary { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; font-size: 15px; padding: 16px 20px; background: var(--olmnp-surface-muted); border-radius: 10px; margin-bottom: 16px; }
        .sim-summary span { font-weight: 700; font-size: 17px; }
        .sim-summary .op { color: var(--olmnp-fg-subtle); font-weight: 400; }
        .sim-details-toggle { cursor: pointer; color: var(--olmnp-info-accent); font-size: 14px; font-weight: 500; border: none; background: none; padding: 0; }
        .sim-details-toggle:hover { text-decoration: underline; }
        @media (max-width: 768px) { .sim-grid-2, .sim-grid-3 { grid-template-columns: 1fr; } .sim-summary { font-size: 13px; } .sim-summary span { font-size: 15px; } }
    </style>

    {{-- Persist selections in localStorage --}}
    <div x-data="{
        init() {
            const savedYear = localStorage.getItem('sim_year');
            const savedAbatement = localStorage.getItem('sim_abatement');
            if (savedYear) $wire.set('year', parseInt(savedYear));
            if (['30', '50'].includes(savedAbatement)) $wire.set('abatement', savedAbatement);
        }
    }"></div>

    <div>
        {{-- Filtres --}}
        <div class="sim-grid sim-grid-2" style="margin-bottom: 24px;">
            <div>
                <div class="sim-label">Année</div>
                <select wire:model.live="year" class="sim-select" x-on:change="localStorage.setItem('sim_year', $event.target.value)">
                    @for($y = date('Y') + 1; $y >= date('Y') - 5; $y--)
                        <option value="{{ $y }}">{{ $y }}</option>
                    @endfor
                </select>
            </div>
            <div>
                <div class="sim-label">Abattement micro-BIC</div>
                <select wire:model.live="abatement" class="sim-select" x-on:change="localStorage.setItem('sim_abatement', $event.target.value)">
                    {{-- Deux taux seulement pour une location meublée (loi Le Meur, revenus
                         2025 et suivants). Le 71 % proposé jusqu'ici était celui des ventes de
                         marchandises — et l'ancien taux des meublés classés : un loueur
                         pouvait le prendre pour le sien. --}}
                    <option value="30">30% (meublé de tourisme non classé)</option>
                    <option value="50">50% (longue durée, ou meublé de tourisme classé)</option>
                </select>
            </div>
        </div>

        @php $r = $this->simulationResults; @endphp

        @if($r['empty'] ?? false)
            <div class="sim-card" style="text-align: center; padding: 48px;">
                <p style="font-size: 18px; color: var(--olmnp-fg-muted);">Ajoutez un bien immobilier pour lancer la simulation.</p>
            </div>
        @else
            {{-- Résumé rapide du calcul --}}
            <div class="sim-summary">
                <span class="positive">{{ $r['net_income'] }} €</span>
                <span class="op">recettes</span>
                <span class="op">−</span>
                <span class="negative">{{ $r['total_expenses'] }} €</span>
                <span class="op">charges</span>
                <span class="op">−</span>
                <span class="negative">{{ $r['capped_depreciation'] }} €</span>
                <span class="op">amortissements</span>
                <span class="op">=</span>
                <span style="font-size:20px;">{{ $r['fiscal_result'] }} €</span>
                <span class="op">{{ $r['is_deficit'] ? 'déficit' : 'imposable' }}</span>
            </div>

            {{-- Comparaison principale --}}
            <div class="sim-grid sim-grid-3">
                <div class="sim-card">
                    <div class="sim-label">CA brut {{ $r['year'] }}</div>
                    <div class="sim-value">{{ $r['gross_income'] }} €</div>
                </div>
                <div class="sim-card sim-card-amber">
                    <div class="sim-label" style="color: var(--olmnp-warning-fg);">Résultat micro-BIC (abattement {{ $r['abatement'] }}%)</div>
                    <div class="sim-value" style="color: var(--olmnp-warning-fg);">{{ $r['micro_bic_result'] }} €</div>
                    @if(! ($r['micro_bic_available'] ?? true))
                        <div class="sim-sub" style="color: var(--olmnp-danger-accent); font-weight: 600;">Non disponible</div>
                    @else
                        <div class="sim-sub" style="color: var(--olmnp-warning-fg);">Base imposable ajoutée au foyer</div>
                    @endif
                </div>
                <div class="sim-card sim-card-green">
                    <div class="sim-label" style="color: var(--olmnp-success-fg);">Résultat régime réel</div>
                    <div class="sim-value" style="color: var(--olmnp-success-fg);">{{ $r['real_result'] }} €</div>
                    <div class="sim-sub" style="color: var(--olmnp-success-accent);">{{ $r['is_deficit'] ? 'Déficit de l\'exercice' : 'Base imposable ajoutée au foyer' }}</div>
                </div>
            </div>

            @if(! ($r['micro_bic_available'] ?? true))
                <div class="sim-verdict sim-verdict-amber">
                    <svg xmlns="http://www.w3.org/2000/svg" style="width:28px;height:28px;color:var(--olmnp-warning-accent);flex-shrink:0;" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.007v.008H12v-.008Z" /></svg>
                    <div>{{ $r['micro_bic_unavailable_reason'] }}</div>
                </div>
            @elseif(! empty($r['micro_bic_warning']))
                <div class="sim-verdict sim-verdict-amber">
                    <div>{{ $r['micro_bic_warning'] }}</div>
                </div>
            @endif

            @if($r['social_contributions'] ?? false)
                <div class="sim-verdict sim-verdict-amber">
                    <div>{{ $r['social_contributions_notice'] }} Leur montant dépend de votre statut social (travailleur indépendant, micro-entrepreneur ou régime général) : le simulateur de l'Urssaf le chiffre pour votre situation.</div>
                </div>
            @endif

            @if($r['depreciation_cap_warning'] ?? null)
                <div class="sim-verdict sim-verdict-amber">
                    <div>{{ $r['depreciation_cap_warning'] }}</div>
                </div>
            @endif

            {{-- Verdict --}}
            @if($r['recommended'] === 'real')
                <div class="sim-verdict sim-verdict-green">
                    <svg xmlns="http://www.w3.org/2000/svg" style="width:28px;height:28px;color:var(--olmnp-success-accent);flex-shrink:0;" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" /></svg>
                    <div>
                        <div style="font-size:16px;font-weight:700;color:var(--olmnp-success-fg);">Le régime réel est plus avantageux de {{ $r['advantage'] }} €</div>
                        <div style="font-size:13px;color:var(--olmnp-success-accent);margin-top:2px;">
                            Économie d'impôt : {{ $r['tax_saving_11'] }} € (TMI 11%) à {{ $r['tax_saving_30'] }} € (TMI 30%)
                            @unless($r['social_contributions'] ?? false)
                                + {{ $r['ps_saving'] }} € de PS
                            @endunless
                        </div>
                    </div>
                </div>
            @else
                <div class="sim-verdict sim-verdict-amber">
                    <svg xmlns="http://www.w3.org/2000/svg" style="width:28px;height:28px;color:var(--olmnp-warning-accent);flex-shrink:0;" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="m11.25 11.25.041-.02a.75.75 0 0 1 1.063.852l-.708 2.836a.75.75 0 0 0 1.063.853l.041-.021M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9-3.75h.008v.008H12V8.25Z" /></svg>
                    <div>
                        <div style="font-size:16px;font-weight:700;color:var(--olmnp-warning-fg);">Le micro-BIC est plus avantageux</div>
                        <div style="font-size:13px;color:var(--olmnp-warning-fg);">Différence : {{ $r['advantage'] }} € en faveur du micro-BIC</div>
                    </div>
                </div>
            @endif

            <script src="https://cdn.jsdelivr.net/npm/chart.js@4"></script>
            {{-- Graphiques (wire:ignore empêche Livewire de détruire les canvas) --}}
            <div wire:ignore>
                {{-- Waterfall --}}
                <div class="sim-card">
                    <h3 style="font-size:15px;font-weight:600;margin-bottom:8px;">Cascade du résultat fiscal</h3>
                    <div class="olmnp-chart" style="--olmnp-chart-h:280px;--olmnp-chart-h-mobile:240px;"><canvas id="simChartWaterfall"></canvas></div>
                </div>
                <div class="sim-grid sim-grid-2">
                    {{-- Barres horizontales comparaison --}}
                    <div class="sim-card">
                        <h3 style="font-size:15px;font-weight:600;margin-bottom:8px;">Base imposable</h3>
                        <div class="olmnp-chart" style="--olmnp-chart-h:120px;--olmnp-chart-h-mobile:120px;"><canvas id="simChartCompare"></canvas></div>
                    </div>
                    {{-- Doughnut --}}
                    <div class="sim-card">
                        <h3 style="font-size:15px;font-weight:600;margin-bottom:8px;">Répartition des déductions</h3>
                        <div class="olmnp-chart" style="--olmnp-chart-h:220px;--olmnp-chart-h-mobile:200px;"><canvas id="simChartDoughnut"></canvas></div>
                    </div>
                </div>
            </div>
            <script>
                (function() {
                    if (window._simCharts) window._simCharts.forEach(c => c.destroy());
                    window._simCharts = [];
                    let d = @json($r['chart_data']);
                    const eur = v => v / 100;
                    const fmt = v => new Intl.NumberFormat('fr-FR', {maximumFractionDigits:0}).format(v) + ' €';

                    // Écouter les mises à jour Livewire (changement année/abattement)
                    document.addEventListener('livewire:initialized', () => {
                        Livewire.on('sim-chart-update', (event) => {
                            d = event.data || event[0]?.data || event;
                            render();
                        });
                    });

                    function render() {
                        if (window._simCharts.length) window._simCharts.forEach(ch => ch.destroy());
                        window._simCharts = [];

                        // 1. Waterfall (floating bars)
                        const netIncome = eur(d.net_income);
                        const expenses = eur(d.total_expenses);
                        const depreciation = eur(d.total_depreciation);
                        const result = eur(d.fiscal_result);

                        const waterfallData = [
                            [0, netIncome],                                      // Recettes: 0 → 14310
                            [netIncome - expenses, netIncome],                   // Charges: tombe
                            [netIncome - expenses - depreciation, netIncome - expenses], // Amort: tombe
                            [0, result],                                          // Résultat: 0 → 1345
                        ];
                        const waterfallColors = ['#34d399', '#f87171', '#fb923c', '#3b82f6'];
                        const waterfallLabels = [
                            'Recettes\n' + fmt(netIncome),
                            'Charges\n-' + fmt(expenses),
                            'Amort.\n-' + fmt(depreciation),
                            'Résultat\n' + fmt(result)
                        ];

                        const wfEl = document.getElementById('simChartWaterfall');
                        if (wfEl) window._simCharts.push(new Chart(wfEl, {
                            type: 'bar',
                            data: {
                                labels: ['Recettes', 'Charges', 'Amort.', 'Résultat'],
                                datasets: [{
                                    data: waterfallData,
                                    backgroundColor: waterfallColors,
                                    borderRadius: 6,
                                    barPercentage: 0.6,
                                }]
                            },
                            options: {
                                responsive: true, maintainAspectRatio: false,
                                animation: { duration: 600 },
                                plugins: {
                                    legend: { display: false },
                                    tooltip: { callbacks: {
                                        label: ctx => { const r = ctx.raw; return fmt(Math.abs(r[1] - r[0])); }
                                    }}
                                },
                                scales: {
                                    y: { beginAtZero: true, ticks: { callback: v => fmt(v) } },
                                    x: { grid: { display: false } }
                                }
                            }
                        }));

                        // 2. Barres horizontales comparaison
                        const cmpEl = document.getElementById('simChartCompare');
                        if (cmpEl) window._simCharts.push(new Chart(cmpEl, {
                            type: 'bar',
                            data: {
                                labels: ['Micro-BIC', 'Régime réel'],
                                datasets: [{
                                    data: [eur(d.micro_bic), eur(d.real)],
                                    backgroundColor: ['#fbbf24', '#34d399'],
                                    borderRadius: 6,
                                    barPercentage: 0.5,
                                }]
                            },
                            options: {
                                indexAxis: 'y',
                                responsive: true, maintainAspectRatio: false,
                                animation: { duration: 600 },
                                plugins: {
                                    legend: { display: false },
                                    tooltip: { callbacks: { label: ctx => 'Base imposable : ' + fmt(ctx.raw) } }
                                },
                                scales: {
                                    x: { beginAtZero: true, ticks: { callback: v => fmt(v) } },
                                    y: { grid: { display: false } }
                                }
                            }
                        }));

                        // 3. Doughnut (compact, légende en bas)
                        const dd = [
                            {l:'Charges',v:d.expenses_dedicated+d.expenses_shared,cl:'#f87171'},
                            {l:'Emprunt',v:d.loan_interest+d.loan_insurance+d.loan_fees,cl:'#fbbf24'},
                            {l:'Amort. immeuble',v:d.dep_building,cl:'#34d399'},
                            {l:'Amort. travaux',v:d.dep_works,cl:'#a3e635'},
                            {l:'Amort. mobilier',v:d.dep_furniture,cl:'#22d3ee'},
                            {l:'Amort. frais acq.',v:d.dep_notary,cl:'#818cf8'},
                        ].filter(x => x.v > 0);

                        const dnEl = document.getElementById('simChartDoughnut');
                        if (dnEl) window._simCharts.push(new Chart(dnEl, {
                            type: 'doughnut',
                            data: {
                                labels: dd.map(x => x.l),
                                datasets: [{ data: dd.map(x => eur(x.v)), backgroundColor: dd.map(x => x.cl), borderWidth: 2, borderColor: '#fff' }]
                            },
                            options: {
                                responsive: true, maintainAspectRatio: false,
                                animation: { duration: 600 },
                                cutout: '55%',
                                plugins: {
                                    legend: { position: 'bottom', labels: { font: {size: 12}, padding: 12, usePointStyle: true, pointStyleWidth: 10 } },
                                    tooltip: { callbacks: { label: ctx => ctx.label + ' : ' + fmt(ctx.raw) } }
                                }
                            }
                        }));
                    }

                    if (typeof Chart !== 'undefined') render();
                    else document.addEventListener('DOMContentLoaded', render);
                })();
            </script>

            {{-- Détail du calcul (accordéon) --}}
            <div class="sim-card" x-data="{ open: false }">
                <div style="display:flex;justify-content:space-between;align-items:center;">
                    <h3 style="font-size:16px;font-weight:700;margin:0;">Détail du calcul régime réel</h3>
                    <button class="sim-details-toggle" x-on:click="open = !open" x-text="open ? 'Masquer ▲' : 'Afficher ▼'"></button>
                </div>
                <div x-show="open" x-collapse style="margin-top:16px;">
                    <div class="olmnp-scroll-x">
                        <table class="sim-table">
                            <tr><td>Recettes brutes</td><td class="text-right positive">{{ $r['gross_income'] }} €</td></tr>
                            <tr><td class="indent">Frais de plateforme</td><td class="text-right negative">-{{ $r['platform_fees'] }} €</td></tr>
                            <tr class="subtotal"><td>= Recettes nettes</td><td class="text-right">{{ $r['net_income'] }} €</td></tr>

                            <tr><td colspan="2" style="padding-top:12px;font-weight:600;">Charges déductibles</td></tr>
                            @foreach($r['expenses_by_category'] as $cat => $data)
                                @if($data['effective'] !== 0)
                                    <tr>
                                        <td class="indent">{{ $data['label'] }}@if($data['shared'] > 0) <span style="color:var(--olmnp-fg-subtle);font-size:13px;">(QP)</span>@endif</td>
                                        <td class="text-right negative">{{ number_format(-$data['effective'] / 100, 0, ',', ' ') }} €</td>
                                    </tr>
                                @endif
                            @endforeach
                            @if($r['loan_interest'] !== '0')
                                <tr><td class="indent">Intérêts d'emprunt <span style="color:var(--olmnp-fg-subtle);font-size:13px;">(QP)</span></td><td class="text-right negative">-{{ $r['loan_interest'] }} €</td></tr>
                            @endif
                            @if($r['loan_insurance'] !== '0')
                                <tr><td class="indent">Assurance emprunteur <span style="color:var(--olmnp-fg-subtle);font-size:13px;">(QP)</span></td><td class="text-right negative">-{{ $r['loan_insurance'] }} €</td></tr>
                            @endif
                            @if($r['loan_fees'] !== '0')
                                <tr><td class="indent">Frais d'emprunt <span style="color:var(--olmnp-fg-subtle);font-size:13px;">(QP)</span></td><td class="text-right negative">-{{ $r['loan_fees'] }} €</td></tr>
                            @endif
                            <tr class="subtotal"><td>= Total charges</td><td class="text-right negative">-{{ $r['total_expenses'] }} €</td></tr>

                            <tr style="background:var(--olmnp-surface-muted);"><td style="font-weight:600;">= Bénéfice avant amortissements</td><td class="text-right" style="font-weight:600;">{{ $r['result_before_depreciation'] }} €</td></tr>

                            <tr><td colspan="2" style="padding-top:12px;font-weight:600;">Amortissements</td></tr>
                            <tr><td class="indent">Immeuble (composants)</td><td class="text-right negative">-{{ $r['depreciation_building'] }} €</td></tr>
                            @if($r['depreciation_works'] !== '0')
                                <tr><td class="indent">Travaux</td><td class="text-right negative">-{{ $r['depreciation_works'] }} €</td></tr>
                            @endif
                            <tr><td class="indent">Mobilier</td><td class="text-right negative">-{{ $r['depreciation_furniture'] }} €</td></tr>
                            <tr><td class="indent">Frais d'acquisition (notaire, agence)</td><td class="text-right negative">-{{ $r['depreciation_notary'] }} €</td></tr>
                            <tr class="subtotal"><td>= Total amortissements</td><td class="text-right negative">-{{ $r['total_depreciation'] }} €</td></tr>

                            @if($r['previous_deferred'] !== '0')
                                <tr><td class="indent">Amortissements reportés des exercices précédents</td><td class="text-right negative">-{{ $r['previous_deferred'] }} €</td></tr>
                            @endif
                            @if($r['deferred_depreciation'] !== '0' || $r['previous_deferred'] !== '0')
                                <tr><td class="indent" style="color:var(--olmnp-warning-accent);">dont plafonné (reporté)</td><td class="text-right" style="color:var(--olmnp-warning-accent);">{{ $r['deferred_depreciation'] }} €</td></tr>
                                <tr class="subtotal"><td>= Amortissement déduit</td><td class="text-right negative">-{{ $r['capped_depreciation'] }} €</td></tr>
                            @endif

                            <tr class="result"><td>= Résultat fiscal ({{ $r['is_deficit'] ? 'déficit' : 'base imposable' }})</td><td class="text-right">{{ $r['fiscal_result'] }} €</td></tr>
                        </table>
                    </div>
                </div>
            </div>

            {{-- Détail amortissements par bien (accordéon) --}}
            <div class="sim-card" x-data="{ open: false }">
                <div style="display:flex;justify-content:space-between;align-items:center;">
                    <h3 style="font-size:16px;font-weight:700;margin:0;">Amortissements par composant</h3>
                    <button class="sim-details-toggle" x-on:click="open = !open" x-text="open ? 'Masquer ▲' : 'Afficher ▼'"></button>
                </div>
                <div x-show="open" x-collapse style="margin-top:16px;">
                    <div class="olmnp-scroll-x">
                        <table class="sim-table">
                            @foreach($r['depreciation_details'] as $propertyName => $dep)
                                <tr><th colspan="2">{{ $propertyName }}</th></tr>
                                @foreach($dep['details'] as $detail)
                                    @if((int) $detail['amount'] > 0)
                                        <tr><td class="indent">{{ $detail['name'] }}</td><td class="text-right">{{ number_format((int) $detail['amount'] / 100, 0, ',', ' ') }} €</td></tr>
                                    @endif
                                @endforeach
                                <tr class="total"><td>Total</td><td class="text-right">{{ number_format((int) $dep['total'] / 100, 0, ',', ' ') }} €</td></tr>
                            @endforeach
                        </table>
                    </div>
                </div>
            </div>

            {{-- Repère de loyer du marché (Carte des loyers, ANIL) --}}
            @php
                $benchmarks = $this->rentBenchmarks;
                $rentMapVintage = $this->rentMapVintage;
                $rentMapDatasetUrl = $this->rentMapDatasetUrl;
            @endphp
            @if(!empty($benchmarks))
                <div class="sim-card">
                    <h3 style="font-size:16px;font-weight:700;margin:0 0 8px;">Repère de loyer du marché</h3>
                    <p class="sim-sub" style="margin-bottom:12px;">
                        Loyer d'annonce d'une location <strong>NON meublée</strong>, charges comprises — ce n'est pas
                        une recette de meublé, seulement un repère du marché de la location vide pour situer vos biens.
                        @if($rentMapVintage !== null)
                            Source :
                            <a href="{{ $rentMapDatasetUrl }}" target="_blank" rel="noopener">« Carte des loyers »</a>
                            ({{ \App\Services\OpenData\RentMapSource::ATTRIBUTION }}), millésime {{ $rentMapVintage }}.
                        @endif
                    </p>
                    <div class="olmnp-scroll-x">
                        <table class="sim-table">
                            <tr><th>Bien</th><th>€/m² (intervalle)</th><th class="text-right">Loyer mensuel estimé</th></tr>
                            @foreach($benchmarks as $b)
                                <tr>
                                    <td>{{ $b['property_name'] }} <span style="color:var(--olmnp-fg-subtle);font-size:13px;">({{ $b['city'] }})</span></td>
                                    @if($b['status'] === 'ok')
                                        <td>{{ $b['per_m2'] }} € <span style="color:var(--olmnp-fg-subtle);font-size:13px;">({{ $b['low_per_m2'] }} - {{ $b['high_per_m2'] }} €)</span>
                                            @if($b['caution'])
                                                <span style="color:var(--olmnp-warning-accent);font-size:13px;">— à interpréter avec prudence (échantillon réduit)</span>
                                            @endif
                                        </td>
                                        <td class="text-right">{{ $b['estimated_monthly'] }} € <span style="color:var(--olmnp-fg-subtle);font-size:13px;">pour {{ $b['surface_m2'] }} m²</span></td>
                                    @elseif($b['status'] === 'unknown_commune')
                                        <td colspan="2" style="color:var(--olmnp-fg-muted);">Commune non renseignée — utilisez « Estimer (DVF) » sur la fiche du bien pour l'identifier.</td>
                                    @else
                                        <td colspan="2" style="color:var(--olmnp-fg-muted);">Aucun repère disponible pour cette commune.</td>
                                    @endif
                                </tr>
                            @endforeach
                        </table>
                    </div>
                </div>
            @endif
        @endif
    </div>

</x-filament-panels::page>
