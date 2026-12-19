<?php

namespace App\Mcp\Tools;

use App\Models\Income;
use App\Models\Lease;
use App\Models\Property;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('Liste les recettes locatives de l\'utilisateur avec filtres optionnels par bien, bail, année, nature (rent/private_use) et plateforme ou source (airbnb, booking, abritel, direct, lease_rent, other). Retourne les montants en euros avec TVA, frais de plateforme et taxe de séjour ; pour un loyer généré depuis un bail, l\'identifiant du bail, la part de charges comprise dans le montant et la date d\'encaissement.')]
#[IsReadOnly]
class ListIncomes extends Tool
{
    protected string $name = 'list_incomes';

    public function handle(Request $request): Response
    {
        $propertyId = $request->get('property_id');
        $year       = $request->get('year');
        $source     = $request->get('source');
        $nature     = $request->get('nature');
        $leaseId    = $request->get('lease_id');

        // Restreindre aux biens de l'utilisateur (BelongsToUserScope actif)
        if ($propertyId !== null) {
            // Vérifie l'appartenance via le scope
            $property    = Property::findOrFail($propertyId);
            $propertyIds = collect([$property->id]);
        } else {
            $propertyIds = Property::pluck('id');
        }

        $query = Income::whereIn('property_id', $propertyIds)
            ->orderBy('income_date', 'desc');

        if ($year !== null) {
            $query->whereYear('income_date', $year);
        }

        if ($source !== null) {
            $query->where('source', $source);
        }

        if ($nature !== null) {
            $query->where('nature', $nature);
        }

        if ($leaseId !== null) {
            // Le scope du bail passe par son bien : celui d'un autre utilisateur rend 404.
            $query->where('lease_id', Lease::findOrFail($leaseId)->id);
        }

        $incomes = $query->get();

        $totalAmount    = $incomes->sum('amount');
        $totalAmountHt  = $incomes->sum('amount_ht');
        $totalPlatformFee = $incomes->sum('platform_fee');
        $totalTouristTax  = $incomes->sum('tourist_tax');
        $totalNetAmount   = $incomes->sum(fn ($i) => (int) $i->net_amount);

        $data = $incomes->map(function (Income $income) {
            return [
                'id'              => $income->id,
                'property_id'     => $income->property_id,
                'lease_id'        => $income->lease_id,
                'income_date'     => $income->income_date?->toDateString(),
                'paid_date'       => $income->paid_date?->toDateString(),
                'nature'          => $income->nature,
                'nature_label'    => (Income::natureLabels()[$income->nature] ?? $income->nature),
                'source'          => $income->source,
                'source_label'    => (Income::sourceLabels()[$income->source] ?? $income->source),
                'amount_eur'      => $income->amount_euros,
                'charges_amount_eur' => bcdiv((string) $income->charges_amount, '100', 2),
                'amount_ht_eur'   => $income->amount_ht_euros,
                'tva_rate'        => $income->tva_rate,
                'tva_collected_eur' => $income->tva_collected_euros,
                'platform_fee_eur'  => bcdiv((string) $income->platform_fee, '100', 2),
                'tourist_tax_eur'   => bcdiv((string) $income->tourist_tax, '100', 2),
                'net_amount_eur'    => bcdiv((string) $income->net_amount, '100', 2),
                'reservation_ref'   => $income->reservation_ref,
                'guest_name'        => $income->guest_name,
                'checkin_date'      => $income->checkin_date?->toDateString(),
                'checkout_date'     => $income->checkout_date?->toDateString(),
            ];
        });

        return Response::json([
            'count'                    => $incomes->count(),
            'total_amount_eur'         => bcdiv((string) $totalAmount, '100', 2),
            'total_amount_ht_eur'      => bcdiv((string) $totalAmountHt, '100', 2),
            'total_platform_fees_eur'  => bcdiv((string) $totalPlatformFee, '100', 2),
            'total_tourist_tax_eur'    => bcdiv((string) $totalTouristTax, '100', 2),
            'total_net_amount_eur'     => bcdiv((string) $totalNetAmount, '100', 2),
            'incomes'                  => $data,
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'property_id' => $schema->integer()->description('Filtrer par identifiant de bien (optionnel)'),
            'year'        => $schema->integer()->description('Filtrer par année fiscale, ex: 2024 (optionnel)'),
            'source'      => $schema->string()->description('Filtrer par plateforme ou source : airbnb, booking, abritel, direct, lease_rent (loyer de bail), other (optionnel)'),
            'nature'      => $schema->string()->description('Filtrer par nature de recette : rent (loyer) ou private_use (avantage en nature — occupation personnelle, optionnel)'),
            'lease_id'    => $schema->integer()->description('Filtrer sur les loyers générés depuis un bail, par son identifiant (voir list_leases, optionnel)'),
        ];
    }
}
