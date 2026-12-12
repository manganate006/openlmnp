<?php

use App\Filament\Pages\LoanDetail;
use App\Filament\Resources\Loans\Pages\EditLoan;
use App\Models\FiscalYear;
use App\Models\Loan;
use App\Models\Property;
use App\Models\User;
use App\Services\FiscalYearService;
use App\Services\LoanService;
use Livewire\Livewire;

/**
 * Issue #31, côté saisie : la date de 1re échéance se pose depuis le formulaire, l'édition
 * régénère le tableau (elle ne le faisait pas, quel que soit le champ modifié), les outils
 * MCP la portent, et la fiche emprunt compare le tableau importé au même calcul.
 */
beforeEach(function () {
    config(['mcp.enabled' => true]);

    $this->user = User::factory()->create(['mcp_enabled' => true]);
    $this->actingAs($this->user);

    $this->property = Property::create([
        'user_id' => $this->user->id, 'name' => 'Studio', 'address' => '1 rue du Test',
        'city' => 'Lyon', 'postal_code' => '69003', 'type' => 'apartment',
        'total_area' => 45, 'rented_area' => 45, 'acquisition_date' => '2026-03-10',
        'acquisition_price' => 20000000, 'land_percentage' => 15,
        'rental_start_date' => '2026-03-10', 'rental_type' => 'seasonal',
        'is_primary_residence' => false,
    ]);

    $this->loan = Loan::create([
        'property_id' => $this->property->id, 'bank_name' => 'Banque', 'amount' => 10000000,
        'annual_rate' => 3.0, 'duration_months' => 240, 'start_date' => '2026-03-10',
        'monthly_payment' => 0, 'insurance_monthly' => 0,
    ]);
    app(LoanService::class)->generateSchedule($this->loan);
});

function firstPaymentRow(Loan $loan): array
{
    $first = $loan->payments()->orderBy('month_number')->first();

    return [$first->payment_date->toDateString(), (int) $first->interest_amount];
}

it('régénère le tableau quand on saisit la date de 1re échéance dans le formulaire', function () {
    Livewire::test(EditLoan::class, ['record' => $this->loan->getRouteKey()])
        ->fillForm(['first_payment_date' => '2026-04-20'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($this->loan->refresh()->first_payment_date->toDateString())->toBe('2026-04-20')
        ->and(firstPaymentRow($this->loan))->toBe(['2026-04-20', 33699]);
});

it('régénère le tableau quand on modifie le taux dans le formulaire', function () {
    Livewire::test(EditLoan::class, ['record' => $this->loan->getRouteKey()])
        ->fillForm(['annual_rate' => 2.4, 'monthly_payment' => 0])
        ->call('save')
        ->assertHasNoFormErrors();

    // 10 000 000 × 2,4 % / 12 : le tableau suit le nouveau taux.
    expect(firstPaymentRow($this->loan))->toBe(['2026-04-10', 20000]);
});

it('recalcule les exercices en brouillon après la modification', function () {
    $year = FiscalYear::create(['user_id' => $this->user->id, 'year' => 2026, 'status' => FiscalYear::STATUS_DRAFT]);
    app(FiscalYearService::class)->recalculateDrafts($this->user->id);
    $before = (int) $year->refresh()->total_expenses;

    Livewire::test(EditLoan::class, ['record' => $this->loan->getRouteKey()])
        ->fillForm(['first_payment_date' => '2026-04-20'])
        ->call('save')
        ->assertHasNoFormErrors();

    // Quote-part 1 : les charges de l'exercice grossissent du seul supplément d'intérêts.
    expect((int) $year->refresh()->total_expenses - $before)->toBe(8699);
});

it('ne recalcule jamais un tableau importé de la banque', function () {
    $this->loan->forceFill(['schedule_source' => Loan::SCHEDULE_IMPORTED])->save();
    $before = $this->loan->payments()->orderBy('month_number')->pluck('interest_amount')->all();

    Livewire::test(EditLoan::class, ['record' => $this->loan->getRouteKey()])
        ->fillForm(['first_payment_date' => '2026-04-20'])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertNotified('Tableau de la banque conservé');

    expect($this->loan->payments()->orderBy('month_number')->pluck('interest_amount')->all())->toBe($before);
});

it('refuse une date de 1re échéance antérieure au déblocage', function () {
    Livewire::test(EditLoan::class, ['record' => $this->loan->getRouteKey()])
        ->fillForm(['first_payment_date' => '2026-03-01'])
        ->call('save')
        ->assertHasFormErrors(['first_payment_date']);

    expect($this->loan->refresh()->first_payment_date)->toBeNull();
});

it('ne touche pas au tableau quand seul le nom de la banque change', function () {
    $this->loan->payments()->where('month_number', 1)->update(['interest_amount' => 12345]);

    Livewire::test(EditLoan::class, ['record' => $this->loan->getRouteKey()])
        ->fillForm(['bank_name' => 'Autre banque'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(firstPaymentRow($this->loan))->toBe(['2026-04-10', 12345]);
});

function callBrokenPeriodTool($test, string $tool, array $arguments): array
{
    $token = $test->user->createToken('test-token');

    // Le beforeEach connecte l'utilisateur en session pour les pages Filament : sans cet
    // oubli, Sanctum reprendrait cette identité (TransientToken) au lieu du jeton MCP.
    \Illuminate\Support\Facades\Auth::forgetGuards();

    $response = $test->withToken($token->plainTextToken)->postJson('/mcp', [
        'jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call',
        'params' => ['name' => $tool, 'arguments' => $arguments],
    ]);
    $response->assertOk();

    return [
        'result' => json_decode($response->json('result.content.0.text', '{}'), true) ?? [],
        'error' => (bool) $response->json('result.isError'),
        'text' => (string) $response->json('result.content.0.text'),
    ];
}

it('crée par MCP un emprunt à 1re période brisée', function () {
    $call = callBrokenPeriodTool($this, 'create_loan', [
        'property_id' => $this->property->id, 'amount' => 100000, 'annual_rate' => 3,
        'duration_months' => 240, 'start_date' => '2026-03-10', 'first_payment_date' => '2026-04-20',
    ]);

    $loan = Loan::find($call['result']['loan_id']);

    expect($call['result']['first_payment_date'])->toBe('2026-04-20')
        ->and($call['result']['end_date'])->toBe('2046-03-20')
        ->and(firstPaymentRow($loan))->toBe(['2026-04-20', 33699]);
});

it('met à jour par MCP la date de 1re échéance et régénère le tableau', function () {
    $call = callBrokenPeriodTool($this, 'update_loan', [
        'loan_id' => $this->loan->id, 'first_payment_date' => '2026-04-20',
    ]);

    expect($call['result']['schedule_regenerated'])->toBeTrue()
        ->and(firstPaymentRow($this->loan))->toBe(['2026-04-20', 33699]);

    $get = callBrokenPeriodTool($this, 'get_loan', ['loan_id' => $this->loan->id]);
    expect($get['result']['first_payment_date'])->toBe('2026-04-20');
});

it('refuse par MCP une 1re échéance antérieure au déblocage', function () {
    $call = callBrokenPeriodTool($this, 'update_loan', [
        'loan_id' => $this->loan->id, 'first_payment_date' => '2026-03-01',
    ]);

    expect($call['error'])->toBeTrue()
        ->and($call['text'])->toContain('après le déblocage')
        ->and($this->loan->refresh()->first_payment_date)->toBeNull();
});

it('compare un tableau importé au théorique en tenant compte de la période brisée', function () {
    $this->loan->update(['first_payment_date' => '2026-04-20']);
    app(LoanService::class)->generateSchedule($this->loan);
    $expected = (int) $this->loan->payments()->whereYear('payment_date', (int) date('Y'))->sum('interest_amount');
    $this->loan->forceFill(['schedule_source' => Loan::SCHEDULE_IMPORTED])->save();

    $gap = Livewire::test(LoanDetail::class, ['loanId' => $this->loan->id])->instance()->theoreticalGap;

    // Tableau « importé » identique au théorique : aucun écart, 1re échéance comprise.
    expect($gap['theoretical'])->toBe($expected)
        ->and($gap['gap'])->toBe(0);
});
