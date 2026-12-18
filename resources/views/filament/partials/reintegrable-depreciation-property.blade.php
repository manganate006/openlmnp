{{--
    Bloc « Amortissements à réintégrer à la revente » de la page Bien (issue #33).

    Pure lecture : `$breakdown` vient de `App\Services\DeductedDepreciationService::
    forProperty()` — cumul réintégrable déduit depuis l'acquisition, détail par année.
--}}
<div class="rid-block">
    <style>
        .rid-block { font-size: 13px; color: var(--olmnp-fg); }
        .rid-intro { margin: 0 0 12px; color: var(--olmnp-fg-muted); line-height: 1.5; }
        .rid-total { font-size: 20px; font-weight: 700; color: var(--olmnp-fg-strong); margin: 0 0 14px; }
        .rid-total-label { font-size: 13px; font-weight: 400; color: var(--olmnp-fg-muted); }
        .rid-table { width: 100%; border-collapse: collapse; }
        .rid-table th, .rid-table td { padding: 6px 10px; border-bottom: 1px solid var(--olmnp-border); text-align: right; }
        .rid-table th:first-child, .rid-table td:first-child { text-align: left; }
        .rid-table thead th { font-weight: 600; color: var(--olmnp-fg-strong); background: var(--olmnp-surface-muted); }
        .rid-warning { margin-top: 14px; padding: 8px 10px; border-radius: 8px; background: var(--olmnp-warning-bg); border: 1px solid var(--olmnp-warning-border); color: var(--olmnp-warning-fg); font-size: 12.5px; line-height: 1.5; }
    </style>

    <p class="rid-intro">
        À la revente, la loi de finances pour 2025 (art. 84, CGI art. 150 VB III) réintègre
        dans la plus-value les amortissements admis en déduction de l'immeuble, des travaux
        et des frais d'acquisition amortis de <strong>ce bien</strong> — jamais ceux du
        mobilier.
    </p>

    @if (($breakdown['cumulative_reintegrable'] ?? 0) <= 0)
        <p class="rid-intro">Aucun amortissement réintégrable n'a encore été déduit pour ce bien.</p>
    @else
        <p class="rid-total">
            {{ number_format($breakdown['cumulative_reintegrable'] / 100, 2, ',', "\u{202F}") }} €
            <span class="rid-total-label">cumulés depuis l'acquisition</span>
        </p>

        <div class="olmnp-scroll-x">
            <table class="rid-table">
                <thead>
                    <tr>
                        <th>Exercice</th>
                        <th>Réintégrable déduit</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach (($breakdown['by_year'] ?? []) as $year => $amount)
                        @if ($amount > 0)
                            <tr>
                                <td>{{ $year }}</td>
                                <td>{{ number_format($amount / 100, 2, ',', "\u{202F}") }} €</td>
                            </tr>
                        @endif
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    <div class="rid-warning">
        Estimation, pas un calcul de plus-value complet&nbsp;: elle ne tient compte ni du
        prix de vente, ni des frais, ni d'un éventuel abattement pour durée de détention. La
        répartition entre réintégrable et mobilier suit une convention propre à l'application
        — aucune instruction BOFiP ne commente encore ce III de l'art. 150 VB.
    </div>
</div>
