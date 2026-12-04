<?php

namespace App\Mcp\Tools;

use App\Models\Expense;
use App\Models\Property;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Description('Met à jour une charge d\'exploitation existante. Seuls les champs fournis sont modifiés (mise à jour partielle). Le montant est en euros ; négatif pour une régularisation (avoir, trop-perçu remboursé).')]
#[IsDestructive]
class UpdateExpense extends Tool
{
    protected string $name = 'update_expense';

    private const VALID_CATEGORIES = [
        'property_tax',
        'insurance',
        'energy',
        'maintenance',
        'supplies',
        'platform_fees',
        'accounting',
        'telecom',
        'travel',
        'cleaning',
        'other',
    ];

    private const VALID_RECURRING_TYPES = ['once', 'monthly', 'quarterly', 'yearly'];

    public function handle(Request $request): Response
    {
        $categoryList  = implode(',', self::VALID_CATEGORIES);
        $recurringList = implode(',', self::VALID_RECURRING_TYPES);

        $validated = $request->validate([
            'expense_id'     => 'required|integer',
            'expense_date'   => 'nullable|date_format:Y-m-d',
            // Pas de `min:0` : un montant négatif saisit une régularisation (OP 3011).
            'amount'         => 'nullable|numeric',
            'category'       => "nullable|in:{$categoryList}",
            'description'    => 'nullable|string|max:500',
            'is_dedicated'   => 'nullable|boolean',
            'business_use_percent' => 'nullable|numeric|min:0|max:100',
            'recurring_type' => "nullable|in:{$recurringList}",
            'tva_rate'       => 'nullable|numeric|min:0|max:100',
            'notes'          => 'nullable|string',
        ]);

        $expense = Expense::findOrFail($validated['expense_id']);

        // Verify ownership: the expense's property must belong to the authenticated user
        Property::findOrFail($expense->property_id);

        $updates = [];

        if (array_key_exists('expense_date', $validated) && $validated['expense_date'] !== null) {
            $updates['expense_date'] = $validated['expense_date'];
        }

        if (array_key_exists('amount', $validated) && $validated['amount'] !== null) {
            $updates['amount'] = (int) bcmul((string) $validated['amount'], '100', 0);
        }

        if (array_key_exists('category', $validated) && $validated['category'] !== null) {
            $updates['category'] = $validated['category'];
        }

        if (array_key_exists('description', $validated) && $validated['description'] !== null) {
            $updates['description'] = $validated['description'];
        }

        if (array_key_exists('is_dedicated', $validated) && $validated['is_dedicated'] !== null) {
            $updates['is_dedicated'] = $validated['is_dedicated'];
        }

        // 100 remet la charge entièrement à la location (NULL en base).
        if (array_key_exists('business_use_percent', $validated) && $validated['business_use_percent'] !== null) {
            $updates['business_use_bp'] = Expense::percentToBp($validated['business_use_percent']);
        }

        if (array_key_exists('recurring_type', $validated) && $validated['recurring_type'] !== null) {
            $updates['recurring_type'] = $validated['recurring_type'];
        }

        if (array_key_exists('tva_rate', $validated) && $validated['tva_rate'] !== null) {
            // Convert percentage to basis points (20% → 2000)
            $updates['tva_rate'] = (int) bcmul((string) $validated['tva_rate'], '100', 0);
        }

        if (array_key_exists('notes', $validated)) {
            $updates['notes'] = $validated['notes'];
        }

        $expense->update($updates);
        $expense->refresh();

        return Response::json([
            'success'        => true,
            'expense_id'     => $expense->id,
            'property_id'    => $expense->property_id,
            'expense_date'   => $expense->expense_date->toDateString(),
            'amount_eur'     => $expense->amount_euros,
            'amount_ht_eur'  => $expense->amount_ht_euros,
            'amount_tva_eur' => $expense->amount_tva_euros,
            'category'       => $expense->category,
            'description'    => $expense->description,
            'is_dedicated'   => $expense->is_dedicated,
            'business_use_percent' => $expense->business_use_bp === null ? null : $expense->business_use_bp / 100,
            'recurring_type' => $expense->recurring_type,
            'notes'          => $expense->notes,
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'expense_id'     => $schema->integer()->description('Identifiant de la charge à mettre à jour')->required(),
            'expense_date'   => $schema->string()->description('Date de la charge au format Y-m-d')->nullable(),
            'amount'         => $schema->number()->description('Montant TTC en euros. Négatif pour une régularisation (avoir, trop-perçu remboursé).')->nullable(),
            'category'       => $schema->string()->description('Catégorie : property_tax, insurance, energy, maintenance, supplies, platform_fees, accounting, telecom, travel, cleaning, other')->nullable(),
            'description'    => $schema->string()->description('Description de la charge')->nullable(),
            'is_dedicated'   => $schema->boolean()->description('Charge 100% dédiée à la location ou au prorata')->nullable(),
            'business_use_percent' => $schema->number()->description("Part d'usage pour la location en pourcentage, pour une charge aussi personnelle (ex: 30 pour un forfait téléphone utilisé à 30 % pour la location). 100 = entièrement à la location. S'applique avant la quote-part surface.")->nullable(),
            'recurring_type' => $schema->string()->description('Type de récurrence : once, monthly, quarterly, yearly')->nullable(),
            'tva_rate'       => $schema->number()->description('Taux de TVA en pourcentage (ex: 20 pour 20%)')->nullable(),
            'notes'          => $schema->string()->description('Notes libres')->nullable(),
        ];
    }
}
