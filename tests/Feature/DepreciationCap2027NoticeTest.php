<?php

use App\Filament\Pages\FiscalYearWizard;
use App\Filament\Pages\Projection;
use App\Filament\Pages\Simulator;
use App\Filament\Pages\Teledeclaration;
use App\Models\FiscalYear;
use App\Models\Income;
use App\Models\Property;
use App\Models\User;
use App\Services\DepreciationService;
use App\Services\DiagnosticReportService;
use App\Services\FiscalYearService;
use App\Services\TaxReturnService;
use App\Support\DepreciationCap2027;
use Livewire\Livewire;

/**
 * Loi n° 2026-1330, art. 17 : le plafond d'amortissement n'est pas encore calculé, tous les
 * résultats au réel à partir de 2026 doivent le dire, et ceux d'avant ne pas en parler.
 */
beforeEach(function () {
    $this->travelTo('2027-01-15');
    $this->user = User::factory()->create();
    $this->actingAs($this->user);
    $property = Property::withoutGlobalScopes()->create([
        'user_id' => $this->user->id, 'name' => 'Studio du plafond', 'address' => '1 rue des Tests',
        'city' => 'Lyon', 'postal_code' => '69001', 'type' => 'apartment',
        'total_area' => 24, 'rented_area' => 24, 'acquisition_date' => '2025-01-01',
        'acquisition_price' => 15_000_000, 'notary_fees' => 0, 'land_percentage' => 15,
        'rental_start_date' => '2025-01-01', 'rental_type' => 'seasonal', 'is_primary_residence' => false,
    ])->fresh();
    app(DepreciationService::class)->generateDefaultComponents($property);
    $this->income = fn (int $year) => Income::create([
        'property_id' => $property->id, 'income_date' => $year . '-06-15', 'amount' => 900_000,
        'platform_fee' => 0, 'source' => 'direct', 'description' => 'Loyers',
    ]);
});

$needle = 'Plafond d\'amortissement non appliqué';

it('avertit dans la liasse à partir de 2026, seulement si un amortissement est déduit', function () {
    $check = function (int $year) {
        $fy = app(FiscalYearService::class)->calculate(app(FiscalYearService::class)->getOrCreate($this->user, $year));

        return collect(app(TaxReturnService::class)->pdfData($fy)['checks'])->firstWhere('id', 'plafond_lf2027');
    };

    expect($check(2026))->toBeNull();

    ($this->income)(2025);
    ($this->income)(2026);
    ($this->income)(2027);

    expect($check(2025))->toBeNull()
        ->and($check(2026)['status'])->toBe(TaxReturnService::CHECK_WARNING)
        ->and($check(2026)['message'])->toContain('10 000 €')->toContain('ne l\'a pas encore confirmé')
        ->and($check(2027)['message'])->toContain('est en outre perdu');
});

it('avertit sur la télédéclaration, la clôture et le simulateur', function () use ($needle) {
    ($this->income)(2025);
    ($this->income)(2026);

    Livewire::test(Teledeclaration::class)->set('year', 2026)->assertSee($needle)
        ->set('year', 2025)->assertDontSee($needle);
    Livewire::test(Simulator::class)->set('year', 2026)->assertSee($needle)
        ->set('year', 2025)->assertDontSee($needle);
    // Chaîne saine (2025 clôturé) : aucune autre alerte ne doit ouvrir le bloc à sa place.
    $service = app(FiscalYearService::class);
    $service->calculate($service->getOrCreate($this->user, 2025))->update(['status' => FiscalYear::STATUS_CLOSED]);
    Livewire::test(FiscalYearWizard::class)->set('data.year', 2026)->assertDontSee('encore en brouillon')->assertSee($needle)
        ->set('data.year', 2025)->assertDontSee($needle);
});

it('avertit dans la projection et ses hypothèses de report', function () {
    ($this->income)(2026);

    Livewire::test(Projection::class)
        ->assertSee('n\'applique pas la loi de finances pour 2027')
        ->assertDontSee('indéfiniment');
});

it('n\'ajoute rien au rapport de diagnostic, collé sur des tickets publics', function () use ($needle) {
    ($this->income)(2026);

    expect(json_encode(app(DiagnosticReportService::class)->build($this->user, 2026), JSON_UNESCAPED_UNICODE))->not->toContain($needle);
});

it('n\'écrit plus nulle part que l\'amortissement se reporte sans limite', function () {
    $files = array_merge(glob(resource_path('views/help/*.blade.php')), glob(resource_path('views/filament/pages/*.blade.php')),
        glob(resource_path('views/pdf/*.blade.php')), glob(app_path('Filament/Pages/*.php')));
    $faulty = array_filter($files, fn (string $file): bool => (bool) preg_match(
        '/(amortissement|différé|excédent|report)[^.]{0,160}(sans limite|indéfiniment)/iu',
        html_entity_decode(strip_tags(preg_replace('/\{\{--.*?--\}\}/s', '', file_get_contents($file)))),
    ));

    expect(array_map('basename', array_values($faulty)))->toBe([])
        ->and(DepreciationCap2027::FIRST_YEAR)->toBe(2026);
});
