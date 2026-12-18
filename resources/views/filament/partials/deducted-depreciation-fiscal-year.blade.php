{{--
    Bloc « Amortissements déduits » de la page Exercice fiscal (issue #33).

    Pure lecture : `$breakdown` vient de `App\Services\DeductedDepreciationService::
    forFiscalYear()`, qui ne rejoue jamais les totaux stockés — il en reconstitue
    seulement la composition (réintégrable / meubles / non ventilé), « de l'exercice »
    vs « repris sur reports ».
--}}
<div class="ddp-block">
    <style>
        .ddp-block { font-size: 13px; color: var(--olmnp-fg); }
        .ddp-intro { margin: 0 0 12px; color: var(--olmnp-fg-muted); line-height: 1.5; }
        .ddp-table { width: 100%; border-collapse: collapse; }
        .ddp-table th, .ddp-table td { padding: 6px 10px; border-bottom: 1px solid var(--olmnp-border); text-align: right; }
        .ddp-table th:first-child, .ddp-table td:first-child { text-align: left; }
        .ddp-table thead th { font-weight: 600; color: var(--olmnp-fg-strong); background: var(--olmnp-surface-muted); }
        .ddp-total td { font-weight: 700; color: var(--olmnp-fg-strong); border-top: 2px solid var(--olmnp-border-strong); }
        .ddp-stock { margin-top: 10px; font-size: 12.5px; color: var(--olmnp-fg-subtle); }
        .ddp-warning { margin-top: 12px; padding: 8px 10px; border-radius: 8px; background: var(--olmnp-warning-bg); border: 1px solid var(--olmnp-warning-border); color: var(--olmnp-warning-fg); font-size: 12.5px; line-height: 1.5; }
    </style>

    @php
        $deducted = $breakdown['deducted'];
        $stockEnd = $breakdown['stock_end'];
        $totalDeducted = $deducted['reintegrable'] + $deducted['furniture'] + $deducted['unallocated'];
    @endphp

    <p class="ddp-intro">
        Ce que cet exercice admet en déduction, réparti selon la convention retenue par
        l'application pour la revente&nbsp;: les amortissements <strong>réintégrables</strong>
        (immeuble, travaux, frais d'acquisition amortis) seront repris dans la plus-value au
        moment de la vente, ceux du <strong>mobilier</strong> ne le seront jamais.
    </p>

    @if ($totalDeducted <= 0)
        <p class="ddp-intro">Aucun amortissement n'est déduit cette année.</p>
    @else
        <div class="olmnp-scroll-x">
            <table class="ddp-table">
                <thead>
                    <tr>
                        <th>Catégorie</th>
                        <th>De l'exercice</th>
                        <th>Repris sur reports</th>
                        <th>Total déduit</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td>Réintégrable (immeuble, travaux, frais)</td>
                        <td>{{ number_format($deducted['from_year']['reintegrable'] / 100, 2, ',', "\u{202F}") }} €</td>
                        <td>{{ number_format($deducted['from_carryforward']['reintegrable'] / 100, 2, ',', "\u{202F}") }} €</td>
                        <td>{{ number_format($deducted['reintegrable'] / 100, 2, ',', "\u{202F}") }} €</td>
                    </tr>
                    <tr>
                        <td>Mobilier (non réintégrable)</td>
                        <td>{{ number_format($deducted['from_year']['furniture'] / 100, 2, ',', "\u{202F}") }} €</td>
                        <td>{{ number_format($deducted['from_carryforward']['furniture'] / 100, 2, ',', "\u{202F}") }} €</td>
                        <td>{{ number_format($deducted['furniture'] / 100, 2, ',', "\u{202F}") }} €</td>
                    </tr>
                    @if ($deducted['unallocated'] > 0)
                        <tr>
                            <td>Non ventilé (report d'ouverture d'une reprise)</td>
                            <td>{{ number_format($deducted['from_year']['unallocated'] / 100, 2, ',', "\u{202F}") }} €</td>
                            <td>{{ number_format($deducted['from_carryforward']['unallocated'] / 100, 2, ',', "\u{202F}") }} €</td>
                            <td>{{ number_format($deducted['unallocated'] / 100, 2, ',', "\u{202F}") }} €</td>
                        </tr>
                    @endif
                    <tr class="ddp-total">
                        <td>Total déduit</td>
                        <td></td>
                        <td></td>
                        <td>{{ number_format($totalDeducted / 100, 2, ',', "\u{202F}") }} €</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <p class="ddp-stock">
            Stock de report en fin d'exercice&nbsp;: réintégrable
            {{ number_format($stockEnd['reintegrable'] / 100, 2, ',', "\u{202F}") }} €,
            mobilier {{ number_format($stockEnd['furniture'] / 100, 2, ',', "\u{202F}") }} €
            @if ($stockEnd['unallocated'] > 0)
                , non ventilé {{ number_format($stockEnd['unallocated'] / 100, 2, ',', "\u{202F}") }} €
            @endif
            .
        </p>
    @endif

    <div class="ddp-warning">
        Estimation selon la convention retenue par l'application pour répartir un
        amortissement entre ce qui est réintégrable à la revente et ce qui ne l'est pas
        (CGI art. 150 VB III, issu de la loi de finances pour 2025) — aucune instruction
        BOFiP ne commente encore ce texte.
    </div>
</div>
