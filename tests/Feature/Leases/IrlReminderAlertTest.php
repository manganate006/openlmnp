<?php

use App\Filament\Widgets\AlertBanner;
use App\Models\Lease;
use App\Models\Property;
use App\Models\User;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

/**
 * Rappel de révision IRL sur le tableau de bord (OP 1178, discussion #15) — branché sur
 * `AlertBanner`, le mécanisme d'alertes déjà existant, même patron que l'alerte DPE
 * (`tests/Feature/Dpe/DpeAlertBannerTest.php`).
 */
function proprietaireAvecBail(array $leaseOverrides = []): array
{
    $user = User::factory()->create(['onboarding_dismissed_at' => now()]);

    $property = Property::create([
        'user_id' => $user->id,
        'name' => 'Studio Révisable',
        'address' => '1 rue de la République',
        'city' => 'Lyon',
        'postal_code' => '69003',
        'type' => 'apartment',
        'total_area' => 40,
        'rented_area' => 40,
        'acquisition_date' => '2022-01-01',
        'acquisition_price' => 20_000_000,
        'land_percentage' => 15,
        'rental_start_date' => '2022-03-01',
        'rental_type' => Property::RENTAL_LONG_TERM,
        'is_primary_residence' => false,
    ]);

    $lease = Lease::create(array_merge([
        'property_id' => $property->id,
        'tenant_name' => 'Camille Martin',
        'start_date' => '2025-03-10',
        'rent_amount' => 65000,
        'charges_amount' => 5000,
        'charges_mode' => Lease::CHARGES_PROVISIONS,
        'due_day' => 5,
    ], $leaseOverrides));

    return [$user, $property, $lease];
}

beforeEach(fn () => CarbonImmutable::setTestNow('2026-03-01 10:00:00'));
afterEach(fn () => CarbonImmutable::setTestNow());

it('warns on the dashboard about an upcoming IRL review', function () {
    [$user] = proprietaireAvecBail();

    Livewire::actingAs($user)
        ->test(AlertBanner::class)
        ->assertSee('Révision IRL à prévoir — bail de Camille Martin');
});

it('says nothing about an IRL review far from the anniversary', function () {
    [$user] = proprietaireAvecBail();

    CarbonImmutable::setTestNow('2026-09-01 10:00:00');

    Livewire::actingAs($user)
        ->test(AlertBanner::class)
        ->assertDontSee('Révision IRL');
});

it('says nothing about an IRL review once the lease has ended', function () {
    [$user] = proprietaireAvecBail(['end_date' => '2026-01-31']);

    Livewire::actingAs($user)
        ->test(AlertBanner::class)
        ->assertDontSee('Révision IRL');
});
