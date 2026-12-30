<?php

use App\Filament\Pages\Dashboard;
use App\Filament\Pages\FiscalYearWizard;
use App\Filament\Pages\Projection;
use App\Filament\Pages\Simulator;
use App\Filament\Resources\FiscalYears\Pages\ListFiscalYears;
use App\Filament\Widgets\FiscalOverview;
use App\Models\Expense;
use App\Models\FiscalYear;
use App\Models\Furniture;
use App\Models\Income;
use App\Models\Loan;
use App\Models\Property;
use App\Models\PropertyWork;
use App\Models\User;
use App\Services\DepreciationService;
use App\Services\FiscalYearService;
use App\Services\LoanService;
use App\Services\TaxReturnService;
use Illuminate\Support\Facades\Auth;
use Livewire\Livewire;

/**
 * Un seul résultat dans toute l'application : celui de la liasse (2.7.2).
 *
 * Jusqu'à la 2.7.1, le tableau de bord refaisait l'addition sans l'emprunt ni les commissions,
 * et le simulateur, la projection et l'assistant de clôture avaient chacun leur propre calcul.
 * Pour chaque dossier ci-dessous (montants inventés), tout écran et tout outil MCP qui affiche un
 * résultat, des charges ou une dotation doit rendre les montants de la 2033-B, au centime.
 *
 * Un nouvel écran qui affiche un résultat s'ajoute ici.
 */
const COHERENCE_YEAR = 2025;

/** Dossier de test de l'exercice 2025, brouillon enregistré. */
function coherenceDossier(string $id): FiscalYear
{
    $case = [
        // Emprunt avec assurance et frais, commissions, travaux, frais d'acquisition amortis.
        'emprunt et commissions' => ['income' => 2_400_000, 'fees' => 72_000, 'expense' => 150_001],
        // Studio dans un logement plus grand : charges partagées et emprunt au prorata.
        'quote-part' => ['income' => 1_500_000, 'fees' => 45_000, 'expense' => 333_333, 'property' => ['total_area' => 90, 'rented_area' => 31]],
        // Bien assujetti : montants HT (taux de TVA en centièmes de pour cent).
        'tva' => ['income' => 3_300_000, 'fees' => 99_000, 'expense' => 240_000, 'tva' => 2000, 'property' => ['tva_regime' => Property::TVA_LIABLE]],
        // Charges supérieures aux recettes : déficit, dotation entièrement différée.
        'indivision en déficit' => ['income' => 500_000, 'fees' => 15_000, 'expense' => 700_000, 'user' => [
            'is_indivision' => true,
            'co_owners' => [['name' => 'Camille Exemple', 'share_bp' => 3333], ['name' => 'Dominique Exemple', 'share_bp' => 6667]],
        ]],
        // Amortissements différés de l'exercice précédent repris cette année.
        'report de N-1' => ['income' => 2_800_000, 'fees' => 84_000, 'expense' => 100_000, 'previous' => 600_000],
    ][$id];

    $user = User::factory()->create($case['user'] ?? []);
    $property = Property::forceCreate(array_merge([
        'user_id' => $user->id, 'name' => 'Bien test', 'address' => '1 rue test', 'city' => 'Lyon',
        'postal_code' => '69003', 'type' => 'apartment', 'total_area' => 50, 'rented_area' => 50,
        'acquisition_date' => '2023-01-01', 'acquisition_price' => 20_000_000, 'notary_fees' => 1_500_000,
        'agency_fees' => 0, 'acquisition_fees_treatment' => Property::ACQUISITION_FEES_AMORTIZED,
        'acquisition_fees_duration' => 20, 'land_percentage' => 15, 'rental_start_date' => '2023-01-01',
        'rental_type' => 'seasonal', 'tva_regime' => Property::TVA_EXEMPT, 'is_primary_residence' => false,
    ], $case['property'] ?? []));
    app(DepreciationService::class)->generateDefaultComponents($property);
    $vat = $case['tva'] ?? 0;

    foreach (isset($case['previous']) ? [COHERENCE_YEAR - 1 => $case['previous'], COHERENCE_YEAR => $case['income']] : [COHERENCE_YEAR => $case['income']] as $year => $income) {
        Income::create(['property_id' => $property->id, 'income_date' => "{$year}-07-10", 'amount' => $income,
            'platform_fee' => $year === COHERENCE_YEAR ? $case['fees'] : 0, 'tva_rate' => $vat ? 1000 : 0, 'source' => Income::SOURCE_AIRBNB]);
    }
    foreach ([[true, 'supplies'], [false, 'property_tax'], [false, 'insurance']] as [$dedicated, $category]) {
        Expense::create(['property_id' => $property->id, 'expense_date' => COHERENCE_YEAR . '-03-12', 'category' => $category,
            'description' => 'Charge test', 'amount' => $case['expense'], 'tva_rate' => $vat, 'is_dedicated' => $dedicated]);
    }
    PropertyWork::create(['property_id' => $property->id, 'description' => 'Salle de bain', 'amount' => 800_000,
        'tva_rate' => $vat, 'work_date' => '2024-01-01', 'duration_years' => 10, 'is_dedicated' => true]);
    Furniture::create(['property_id' => $property->id, 'description' => 'Lit', 'amount' => 120_000,
        'tva_rate' => $vat, 'purchase_date' => '2024-01-01', 'duration_years' => 5, 'is_dedicated' => true]);
    $loan = Loan::create(['property_id' => $property->id, 'bank_name' => 'Banque test', 'amount' => 12_000_000,
        'annual_rate' => 2.35, 'duration_months' => 240, 'start_date' => '2023-01-05', 'monthly_payment' => 0,
        'insurance_monthly' => 1_733, 'fees_amount' => 90_000, 'fees_paid_on' => COHERENCE_YEAR . '-02-01']);
    app(LoanService::class)->generateSchedule($loan, true);

    $service = app(FiscalYearService::class);
    if (isset($case['previous'])) {
        $service->getOrCreate($user, COHERENCE_YEAR - 1);
    }

    return $service->getOrCreate($user, COHERENCE_YEAR);
}

/** Montants de la 2033-B d'un dossier, référence de tous les écrans. @return array<string, int> */
function liasseReference(FiscalYear $fiscalYear): array
{
    $properties = Property::withoutGlobalScopes()->where('user_id', $fiscalYear->user_id)->get();
    $form = app(TaxReturnService::class)->compute2033B($fiscalYear, $properties, (int) $fiscalYear->year);

    return [
        'result' => (int) $form['352'] - (int) $form['354'],
        'income' => (int) $form['218'],
        'expenses' => (int) $form['242'] + (int) $form['244'] + (int) $form['294'],
        'depreciation' => (int) $form['254'],
        'fees' => (int) Income::withoutGlobalScopes()->whereIn('property_id', $properties->pluck('id'))
            ->whereYear('income_date', $fiscalYear->year)->sum('platform_fee'),
    ];
}

function consistencyCall(object $target, string $method, mixed ...$args): mixed
{
    return (new ReflectionMethod($target, $method))->invoke($target, ...$args);
}

/** @param  array<string, mixed>  $arguments  @return array<string, mixed> */
function consistencyMcp(User $user, string $tool, array $arguments): array
{
    config(['mcp.enabled' => true]);
    $user->forceFill(['mcp_enabled' => true])->save();
    Auth::forgetGuards();

    $response = test()->withToken($user->createToken('coherence', ['mcp:read', 'mcp:write', '*'])->plainTextToken)
        ->postJson('/mcp', [
            'jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call',
            'params' => ['name' => $tool, 'arguments' => $arguments],
        ])->assertOk();

    expect($response->json('result.isError'))->not->toBeTrue("{$tool} : " . $response->json('result.content.0.text'));

    return json_decode((string) $response->json('result.content.0.text'), true, 512, JSON_THROW_ON_ERROR);
}

function euroCents(mixed $euros): int
{
    return (int) round((float) $euros * 100);
}

dataset('dossiers de cohérence', [
    'emprunt et commissions', 'quote-part', 'tva', 'indivision en déficit', 'report de N-1',
]);

it('covers a loan, fees, a deficit and a carry-forward with these cases', function () {
    $loan = coherenceDossier('emprunt et commissions');
    $row = app(TaxReturnService::class)->resultSummary($loan->user, COHERENCE_YEAR);
    $retained = $row['breakdown']['properties'][0];

    expect($retained['loans_retained_interest'])->toBeGreaterThan(0)
        ->and($retained['loans_retained_insurance'])->toBeGreaterThan(0)
        ->and($retained['loans_retained_fees'])->toBe(90_000)
        ->and($row['platform_fees'])->toBe(72_000)
        ->and($row['fiscal_result'])->toBeGreaterThan(0)
        ->and(coherenceDossier('indivision en déficit')->fiscal_result)->toBeLessThan(0)
        ->and(coherenceDossier('report de N-1')->previous_deferred)->toBeGreaterThan(0);
});

it('shows the tax return result on every screen', function (string $id) {
    $fiscalYear = coherenceDossier($id);
    $year = COHERENCE_YEAR;
    $liasse = liasseReference($fiscalYear);
    $this->actingAs($fiscalYear->user);

    // Tableau de bord
    $widget = consistencyCall(new FiscalOverview, 'calculateYear', Property::all(), $year);
    expect([$widget['fiscalResult'], $widget['totalIncome'], $widget['totalExpenses'], $widget['totalDepreciation']])
        ->toBe([$liasse['result'], $liasse['income'], $liasse['expenses'], $liasse['depreciation']], 'tableau de bord');

    // Projection
    $page = new Projection;
    $page->startYear = $year;
    $page->projectionYears = 1;
    $row = $page->projectionData()['rows'][0];
    expect([$row['fiscal_result'], $row['income'], $row['expenses'], $row['dep_total'], $row['estimated']])
        ->toBe([$liasse['result'], $liasse['income'], $liasse['expenses'], $liasse['depreciation'], false], 'projection')
        // Les colonnes de la dotation retombent sur son total.
        ->and($row['dep_building'] + $row['dep_works'] + $row['dep_furniture'] + $row['dep_acquisition_fees'])
        ->toBe($row['dep_total'], 'projection, détail de la dotation');

    // Assistant de clôture
    $wizard = new FiscalYearWizard;
    $wizard->data = ['year' => $year];
    expect(consistencyCall($wizard, 'getFiscalResult'))->toBe($liasse['result'], 'assistant de clôture')
        ->and(consistencyCall($wizard, 'getYearIncomeCents'))->toBe($liasse['income'] - $liasse['fees'])
        ->and(consistencyCall($wizard, 'getYearExpensesCents'))->toBe($liasse['expenses'] - $liasse['fees']);

    // Liste des exercices, y compris quand le brouillon enregistré est périmé
    FiscalYear::whereKey($fiscalYear->id)->update(['fiscal_result' => 1, 'total_income' => 1, 'total_expenses' => 1]);
    Livewire::test(ListFiscalYears::class)
        ->assertTableColumnStateSet('fiscal_result', $liasse['result'], $fiscalYear->id)
        ->assertTableColumnStateSet('total_income', $liasse['income'] - $liasse['fees'], $fiscalYear->id);

    // Simulateur
    $simulator = Livewire::withQueryParams(['year' => $year])->test(Simulator::class)->instance()->simulationResults();
    $chart = $simulator['chart_data'];
    expect($chart['fiscal_result'])->toBe($liasse['result'], 'simulateur')
        ->and($chart['real'])->toBe($liasse['result'], 'simulateur, comparaison')
        ->and($chart['net_income'])->toBe($liasse['income'] - $liasse['fees'])
        ->and($chart['total_expenses'])->toBe($liasse['expenses'] - $liasse['fees'])
        ->and($chart['net_income'] - $chart['total_expenses'] - $chart['total_depreciation'])->toBe($chart['fiscal_result'], 'simulateur, addition')
        ->and($chart['dep_building'] + $chart['dep_works'] + $chart['dep_furniture'] + $chart['dep_notary'])->toBe($liasse['depreciation'], 'simulateur, dotation');
})->with('dossiers de cohérence');

it('returns the tax return result from every MCP tool', function (string $id) {
    $fiscalYear = coherenceDossier($id);
    $year = COHERENCE_YEAR;
    $liasse = liasseReference($fiscalYear);
    $user = $fiscalYear->user;

    // Brouillon périmé : aucun outil ne doit rendre les colonnes enregistrées telles quelles.
    FiscalYear::withoutGlobalScopes()->whereKey($fiscalYear->id)
        ->update(['fiscal_result' => 1, 'total_income' => 1, 'total_expenses' => 1, 'total_depreciation' => 1]);

    $netIncome = $liasse['income'] - $liasse['fees'];
    $netExpenses = $liasse['expenses'] - $liasse['fees'];

    $summary = consistencyMcp($user, 'get_dashboard_summary', ['year' => $year]);
    expect(euroCents($summary['result']['fiscal_result_eur']))->toBe($liasse['result'], 'get_dashboard_summary')
        ->and(euroCents($summary['result']['gross_income_eur']))->toBe($liasse['income'])
        ->and(euroCents($summary['result']['deductible_expenses_eur']))->toBe($liasse['expenses'])
        ->and(euroCents($summary['result']['depreciation_eur']))->toBe($liasse['depreciation'])
        ->and(euroCents($summary['fiscal_year']['fiscal_result_eur']))->toBe($liasse['result']);

    $exercise = consistencyMcp($user, 'get_fiscal_year', ['year' => $year]);
    expect(euroCents($exercise['fiscal_result_eur']))->toBe($liasse['result'], 'get_fiscal_year')
        ->and(euroCents($exercise['total_income_eur']))->toBe($netIncome)
        ->and(euroCents($exercise['total_expenses_eur']))->toBe($netExpenses)
        ->and(euroCents($exercise['total_depreciation_eur']))->toBe($liasse['depreciation']);

    $list = collect(consistencyMcp($user, 'list_fiscal_years', [])['fiscal_years'])->firstWhere('year', $year);
    expect(euroCents($list['fiscal_result_eur']))->toBe($liasse['result'], 'list_fiscal_years')
        ->and(euroCents($list['total_expenses_eur']))->toBe($netExpenses);

    $comparison = consistencyMcp($user, 'compare_micro_bic', ['year' => $year])['real_regime'];
    expect(euroCents($comparison['taxable_result_eur']))->toBe($liasse['result'], 'compare_micro_bic')
        ->and(euroCents($comparison['total_income_eur']))->toBe($netIncome)
        ->and(euroCents($comparison['total_expenses_eur']))->toBe($netExpenses);

    $simulation = consistencyMcp($user, 'get_simulation', ['year' => $year]);
    expect(euroCents($simulation['real_result_euros']))->toBe($liasse['result'], 'get_simulation')
        ->and(euroCents($simulation['expenses_total_euros']))->toBe($liasse['expenses']);

    $projection = consistencyMcp($user, 'get_projection', ['start_year' => $year, 'years' => 1]);
    $row = collect($projection)->first(fn ($value) => is_array($value) && isset($value[0]['fiscal_result_euros']))[0];
    expect(euroCents($row['fiscal_result_euros']))->toBe($liasse['result'], 'get_projection')
        ->and(euroCents($row['expenses_euros']))->toBe($liasse['expenses'])
        ->and(euroCents($row['dep_total_euros']))->toBe($liasse['depreciation']);

    // En dernier : ces deux outils recalculent et enregistrent le brouillon.
    expect(euroCents(consistencyMcp($user, 'compute_fiscal_year', ['year' => $year])['fiscal_result_eur']))->toBe($liasse['result'], 'compute_fiscal_year')
        ->and(euroCents(consistencyMcp($user, 'generate_tax_return', ['year' => $year])['declaration_summary']['fiscal_result_eur']))->toBe($liasse['result'], 'generate_tax_return');
})->with('dossiers de cohérence');

it('counts the loan and the platform fees on the dashboard', function () {
    $fiscalYear = coherenceDossier('emprunt et commissions');
    $this->actingAs($fiscalYear->user);
    $this->travelTo(COHERENCE_YEAR . '-12-15');
    $euros = fn (int $cents) => number_format($cents / 100, 0, ',', ' ') . ' €';
    $summary = app(TaxReturnService::class)->resultSummary($fiscalYear->user, COHERENCE_YEAR);
    $retained = $summary['breakdown']['properties'][0];

    Livewire::test(FiscalOverview::class)
        ->assertSee($euros($summary['fiscal_result']))
        ->assertSee($euros($summary['expenses']))
        // L'ancienne addition : ni commissions, ni emprunt dans les charges.
        ->assertDontSee($euros($summary['expenses'] - $summary['platform_fees'] - $retained['loans_retained']));
});

it('follows a new expense at once, without recomputing the draft', function () {
    $fiscalYear = coherenceDossier('emprunt et commissions');
    $year = COHERENCE_YEAR;
    $this->actingAs($fiscalYear->user);
    $before = $fiscalYear->fiscal_result;

    Expense::create([
        'property_id' => Property::value('id'), 'expense_date' => "{$year}-11-05", 'category' => 'supplies',
        'description' => 'Ampoules', 'amount' => 10_000, 'is_dedicated' => true,
    ]);

    expect(consistencyCall(new FiscalOverview, 'calculateYear', Property::all(), $year)['fiscalResult'])->toBe($before - 10_000);
    Livewire::test(ListFiscalYears::class)->assertTableColumnStateSet('fiscal_result', $before - 10_000, $fiscalYear->id);
    // Afficher n'écrit rien : la colonne garde le dernier calcul enregistré.
    expect((int) $fiscalYear->fresh()->fiscal_result)->toBe((int) $before);
});

it('renders no dashboard link with an empty segment', function (?string $id) {
    $user = $id === null ? User::factory()->create() : coherenceDossier($id)->user;
    $html = $this->actingAs($user)->get(Dashboard::getUrl())->assertOk()->getContent();
    foreach (app(\Filament\Panel::class)->getWidgets() ?: \Filament\Facades\Filament::getWidgets() as $widget) {
        $class = is_string($widget) ? $widget : $widget->widget;
        if ($class::canView()) {
            $html .= Livewire::test($class)->html();
        }
    }

    preg_match_all('/href="([^"]*)"/', $html, $matches);
    $broken = array_filter($matches[1], fn (string $href) => str_contains(preg_replace('#^https?://#', '', $href), '//'));

    expect($matches[1])->not->toBeEmpty()->and(array_values($broken))->toBe([]);
})->with(['sans bien' => [null], 'avec un bien' => ['emprunt et commissions']]);

it('renders no property tab without a property', function () {
    expect(trim((string) $this->blade('<x-property-tabs :propertyId="null" />')))->toBe('')
        ->and((string) $this->blade('<x-property-tabs :propertyId="7" />'))->toContain('/properties/7/edit');
});

it('marks the estimated years of the projection and keeps the loan on its schedule', function () {
    $fiscalYear = coherenceDossier('emprunt et commissions');
    $year = COHERENCE_YEAR;
    $this->actingAs($fiscalYear->user);
    $this->travelTo("{$year}-12-15");

    $page = Livewire::test(Projection::class)->set('startYear', $year)->set('projectionYears', 3)
        ->assertOk()->assertSee(($year + 1) . ' *')->assertDontSee($year . ' *');
    $stable = $page->instance()->projectionData()['rows'];
    $growing = $page->set('expenseGrowth', 10)->instance()->projectionData()['rows'];

    expect(array_column($stable, 'estimated'))->toBe([false, true, true])
        // L'année de la liasse ne bouge pas avec les hypothèses.
        ->and($growing[0]['expenses'])->toBe($stable[0]['expenses'])
        ->and($growing[1]['expenses'])->toBeGreaterThan($stable[1]['expenses'])
        // +10 % sur les seules charges courantes : moins que 10 % du total, emprunt compris.
        ->and($growing[1]['expenses'])->toBeLessThan((int) ($stable[1]['expenses'] * 1.1));
});

it('taxes the income minus the allowance at the micro-BIC of an unclassified rental', function () {
    $fiscalYear = coherenceDossier('emprunt et commissions');
    Property::withoutGlobalScopes()->update(['tourism_classification' => Property::CLASSIFICATION_UNCLASSIFIED]);
    $this->actingAs($fiscalYear->user);

    // 24 000 € moins 30 % d'abattement ; le tableau de bord affichait 7 200 €.
    expect(consistencyCall(new FiscalOverview, 'calculateYear', Property::all(), COHERENCE_YEAR)['microBicResult'])->toBe(1_680_000);
});
