<?php

use App\Filament\Resources\Expenses\Pages\CreateExpense;
use App\Filament\Resources\Expenses\Pages\ListExpenses;
use App\Models\AccountingEntry;
use App\Models\Expense;
use App\Models\FiscalYear;
use App\Models\Property;
use App\Models\User;
use App\Services\AccountingEntryService;
use App\Services\FecService;
use App\Services\FiscalYearService;
use Livewire\Livewire;

/**
 * Charge de régularisation en montant négatif (avoir, trop-perçu remboursé — OP 3011).
 *
 * Demande de @stuckert5 (issue GitHub #27) : rien n'empêchait vraiment la saisie, mais
 * l'écriture comptable générée pour une charge négative gardait le sens d'une charge
 * normale (débit sur la charge, crédit sur la banque) au lieu de s'inverser — un débit
 * ou un crédit négatif, invalide dans le FEC (art. A47 A-1 du LPF : les deux colonnes
 * sont des montants positifs, c'est la colonne qui porte le sens).
 */
function bienRegularisation(User $user, array $attrs = []): Property
{
    return Property::forceCreate($attrs + [
        'user_id' => $user->id, 'name' => 'Studio Avoir', 'address' => '1 rue de l\'Avoir',
        'city' => 'Lyon', 'postal_code' => '69003', 'type' => 'apartment',
        'total_area' => 40, 'rented_area' => 40, 'acquisition_date' => '2022-01-01',
        'acquisition_price' => 20000000, 'notary_fees' => 0, 'land_percentage' => 15,
        'rental_start_date' => '2022-03-01', 'rental_type' => 'seasonal',
        'is_primary_residence' => false,
    ]);
}

beforeEach(function () {
    $this->user = User::factory()->create();
});

// --- Saisie ---------------------------------------------------------------------------

it('accepts a negative amount from the Filament form and keeps it in the stored charge', function () {
    $this->actingAs($this->user);
    $property = bienRegularisation($this->user);

    Livewire::test(CreateExpense::class)
        ->fillForm([
            'property_id' => $property->id,
            'expense_date' => '2025-06-10',
            'category' => Expense::CATEGORY_ENERGY,
            'description' => 'Avoir EDF sur facture rectifiée',
            'amount' => '-50.00',
            'is_dedicated' => true,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $expense = Expense::where('description', 'Avoir EDF sur facture rectifiée')->first();
    expect($expense)->not->toBeNull();
    expect($expense->amount)->toBe(-5000);
    expect($expense->amount_ht)->toBe(-5000);
});

// --- Totaux de l'exercice ---------------------------------------------------------------

it('reduces the yearly deductible expenses by the regularization, instead of creating income', function () {
    $property = bienRegularisation($this->user);

    Expense::create([
        'property_id' => $property->id, 'category' => Expense::CATEGORY_MAINTENANCE,
        'description' => 'Plombier', 'amount' => 20000, 'expense_date' => '2025-02-01',
        'is_dedicated' => true, 'tva_rate' => 0,
    ]);
    Expense::create([
        'property_id' => $property->id, 'category' => Expense::CATEGORY_MAINTENANCE,
        'description' => 'Avoir plombier (surfacturation)', 'amount' => -4000, 'expense_date' => '2025-03-01',
        'is_dedicated' => true, 'tva_rate' => 0,
    ]);

    $fy = app(FiscalYearService::class)->getOrCreate($this->user, 2025);
    $totals = app(FiscalYearService::class)->computeTotals($fy);

    // 200 € de charge, 40 € d'avoir repris la même année : 160 € restent déductibles.
    expect($totals['total_expenses'])->toBe(16000);
    // Et surtout : aucune recette n'est créée par cette saisie.
    expect($totals['total_income'])->toBe(0);
});

// --- FEC : jamais de montant négatif -----------------------------------------------------

it('never writes a negative amount in the FEC, even for a regularization', function () {
    $property = bienRegularisation($this->user);

    Expense::create([
        'property_id' => $property->id, 'category' => Expense::CATEGORY_ENERGY,
        'description' => 'Avoir EDF', 'amount' => -7500, 'expense_date' => '2025-04-12',
        'is_dedicated' => true, 'tva_rate' => 0,
    ]);

    $fy = app(FiscalYearService::class)->getOrCreate($this->user, 2025);
    app(FiscalYearService::class)->calculate($fy);

    // Aucune écriture stockée n'est négative (le sens porte l'information, pas le signe).
    expect(AccountingEntry::where('fiscal_year_id', $fy->id)->where('debit', '<', 0)->exists())->toBeFalse();
    expect(AccountingEntry::where('fiscal_year_id', $fy->id)->where('credit', '<', 0)->exists())->toBeFalse();

    $content = app(FecService::class)->render($fy->refresh());

    expect($content)->not->toContain("\t-");
    // Le compte de charge apparaît bien, crédité — c'est l'avoir qui diminue la charge.
    expect($content)->toContain('6061');
});

// --- API MCP -------------------------------------------------------------------------------

function callExpenseTool($test, string $tool, array $arguments)
{
    return $test->withToken($test->token->plainTextToken)
        ->postJson('/mcp', [
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'tools/call',
            'params' => ['name' => $tool, 'arguments' => $arguments],
        ]);
}

it('accepts a negative amount via the create_expense MCP tool', function () {
    config(['mcp.enabled' => true]);
    $this->user->forceFill(['mcp_enabled' => true])->save();
    $this->token = $this->user->createToken('test-token');
    $property = bienRegularisation($this->user);

    $response = callExpenseTool($this, 'create_expense', [
        'property_id' => $property->id,
        'expense_date' => '2025-05-05',
        'amount' => -32.5,
        'category' => 'energy',
        'description' => 'Avoir MCP',
        'is_dedicated' => true,
    ])->assertOk();

    $payload = json_decode($response->json('result.content.0.text', '{}'), true);

    expect($payload['success'])->toBeTrue();
    expect($payload['amount_eur'])->toBe('-32.50');
    expect(Expense::find($payload['expense_id'])->amount)->toBe(-3250);
});

it('accepts a negative amount via the update_expense MCP tool', function () {
    config(['mcp.enabled' => true]);
    $this->user->forceFill(['mcp_enabled' => true])->save();
    $this->token = $this->user->createToken('test-token');
    $property = bienRegularisation($this->user);

    $expense = Expense::create([
        'property_id' => $property->id, 'category' => Expense::CATEGORY_INSURANCE,
        'description' => 'Assurance', 'amount' => 15000, 'expense_date' => '2025-05-01',
        'is_dedicated' => true, 'tva_rate' => 0,
    ]);

    $response = callExpenseTool($this, 'update_expense', [
        'expense_id' => $expense->id,
        'amount' => -15.90,
    ])->assertOk();

    $payload = json_decode($response->json('result.content.0.text', '{}'), true);

    expect($payload['success'])->toBeTrue();
    expect($payload['amount_eur'])->toBe('-15.90');
    expect($expense->fresh()->amount)->toBe(-1590);
});

// --- Liste : repère visuel ---------------------------------------------------------------

it('colors a negative regularization row in the list of expenses', function () {
    $this->actingAs($this->user);
    $property = bienRegularisation($this->user);

    Expense::create([
        'property_id' => $property->id, 'category' => Expense::CATEGORY_ENERGY,
        'description' => 'Avoir EDF', 'amount' => -2000, 'expense_date' => '2025-04-12',
        'is_dedicated' => true, 'tva_rate' => 0,
    ]);

    Livewire::test(ListExpenses::class)
        ->assertTableColumnStateSet('amount', -2000, Expense::where('description', 'Avoir EDF')->first());
});
