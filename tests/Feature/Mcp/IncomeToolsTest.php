<?php

use App\Models\Income;
use App\Models\Property;
use App\Models\User;

/**
 * Outils `create_income`/`update_income`/`get_income`/`list_incomes` — champ `nature`
 * (OP 3221, avantage en nature / occupation personnelle, art. 38 du CGI).
 */
beforeEach(function () {
    config(['mcp.enabled' => true]);

    $this->user = User::factory()->create(['mcp_enabled' => true]);
    $this->token = $this->user->createToken('test-token');

    $this->property = Property::forceCreate([
        'user_id' => $this->user->id,
        'name' => 'Bien MCP',
        'address' => '1 rue du MCP',
        'city' => 'Nantes',
        'postal_code' => '44000',
        'type' => 'apartment',
        'total_area' => 60,
        'rented_area' => 60,
        'acquisition_date' => '2022-01-01',
        'acquisition_price' => 20000000,
        'notary_fees' => 0,
        'land_percentage' => 15,
        'rental_start_date' => '2022-01-01',
        'rental_type' => 'seasonal',
        'is_primary_residence' => false,
    ]);
});

function callIncomeTool($test, string $tool, array $arguments)
{
    return $test->withToken($test->token->plainTextToken)
        ->postJson('/mcp', [
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'tools/call',
            'params' => ['name' => $tool, 'arguments' => $arguments],
        ]);
}

function incomeToolResult($response): array
{
    return json_decode($response->json('result.content.0.text', '{}'), true);
}

it('creates a private-use income via MCP with neutral source/fee/VAT, even if supplied', function () {
    $response = callIncomeTool($this, 'create_income', [
        'property_id' => $this->property->id,
        'income_date' => '2026-07-01',
        'amount' => 3000,
        'nature' => 'private_use',
        'source' => 'airbnb',
        'platform_fee' => 150,
        'tva_rate' => 20,
    ]);

    $response->assertOk();
    $result = incomeToolResult($response);

    expect($result['success'])->toBeTrue()
        ->and($result['nature'])->toBe('private_use')
        ->and($result['source'])->toBe('other')
        ->and($result['platform_fee_eur'])->toBe('0.00')
        ->and($result['amount_ht_eur'])->toBe('3000.00')
        ->and($result['tva_collected_eur'])->toBe('0.00');

    $income = Income::where('property_id', $this->property->id)->first();
    expect($income->nature)->toBe(Income::NATURE_PRIVATE_USE)
        ->and($income->source)->toBe(Income::SOURCE_OTHER)
        ->and($income->platform_fee)->toBe(0)
        ->and($income->tva_rate)->toBe(0);
});

it('creates an ordinary rent income by default, nature omitted', function () {
    $response = callIncomeTool($this, 'create_income', [
        'property_id' => $this->property->id,
        'income_date' => '2026-07-01',
        'amount' => 500,
        'source' => 'airbnb',
    ]);

    $response->assertOk();
    $result = incomeToolResult($response);
    expect($result['nature'])->toBe('rent');

    $income = Income::where('property_id', $this->property->id)->first();
    expect($income->nature)->toBe(Income::NATURE_RENT);
});

it('updates an income to private_use and forces the neutral fields', function () {
    $income = Income::create([
        'property_id' => $this->property->id,
        'income_date' => '2026-07-01',
        'amount' => 100000,
        'platform_fee' => 6000,
        'tva_rate' => 2000,
        'source' => 'airbnb',
    ]);

    $response = callIncomeTool($this, 'update_income', [
        'income_id' => $income->id,
        'nature' => 'private_use',
    ]);

    $response->assertOk();
    $result = incomeToolResult($response);
    expect($result['nature'])->toBe('private_use')
        ->and($result['source'])->toBe('other')
        ->and($result['platform_fee_eur'])->toBe('0.00');

    $income->refresh();
    expect($income->platform_fee)->toBe(0)
        ->and($income->tva_rate)->toBe(0)
        ->and($income->source)->toBe(Income::SOURCE_OTHER);
});

it('exposes nature and its label via get_income', function () {
    $income = Income::create([
        'property_id' => $this->property->id,
        'income_date' => '2026-07-01',
        'amount' => 50000,
        'nature' => 'private_use',
        'source' => 'airbnb',
    ]);

    $response = callIncomeTool($this, 'get_income', ['income_id' => $income->id]);

    $response->assertOk();
    $result = incomeToolResult($response);
    expect($result['nature'])->toBe('private_use')
        ->and($result['nature_label'])->toBe(Income::natureLabels()['private_use']);
});

it('filters list_incomes by nature', function () {
    Income::create([
        'property_id' => $this->property->id, 'income_date' => '2026-06-01',
        'amount' => 100000, 'source' => 'airbnb',
    ]);
    Income::create([
        'property_id' => $this->property->id, 'income_date' => '2026-07-01',
        'amount' => 30000, 'nature' => 'private_use', 'source' => 'airbnb',
    ]);

    $response = callIncomeTool($this, 'list_incomes', [
        'property_id' => $this->property->id,
        'nature' => 'private_use',
    ]);

    $response->assertOk();
    $result = incomeToolResult($response);

    expect($result['count'])->toBe(1)
        ->and($result['incomes'][0]['nature'])->toBe('private_use');
});
