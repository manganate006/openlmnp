<?php

use App\Models\AiUsageLog;
use App\Models\Expense;
use App\Models\FiscalYear;
use App\Models\Property;
use App\Models\User;
use App\Services\InstanceUsageService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

/*
 * Compteurs d'usage anonymes joints au check-in (clé `usage`). Ce qui compte :
 * - des nombres seulement, jamais une valeur saisie par l'utilisateur ;
 * - les comptes de démonstration n'y pèsent pas ;
 * - TELEMETRY_ENABLED=false coupe aussi les compteurs ;
 * - une table absente fait disparaître un compteur, pas le check-in.
 */

beforeEach(function () {
    config([
        'services.telemetry.enabled' => true,
        'services.telemetry.url' => 'https://telemetry.test/api/instances/checkin',
        'services.telemetry.install_type' => 'selfhosted',
        'demo.email' => 'demo@openlmnp.fr',
        'ai.enabled' => false,
        'ai.api_key' => null,
        'ai.allow_user_keys' => true,
    ]);
});

function usageBien(User $user): Property
{
    return Property::create([
        'user_id' => $user->id, 'name' => 'Studio Confidentiel', 'address' => '12 rue Secrète',
        'city' => 'Lyon', 'postal_code' => '69003', 'type' => 'apartment',
        'total_area' => 45, 'rented_area' => 45, 'acquisition_date' => '2022-01-01',
        'acquisition_price' => 20000000, 'land_percentage' => 15,
        'rental_start_date' => '2022-03-01', 'rental_type' => 'seasonal',
        'is_primary_residence' => false,
    ]);
}

function usageJustificatif(Property $property): void
{
    $expense = Expense::create([
        'property_id' => $property->id, 'category' => 'insurance',
        'description' => 'Assurance PNO', 'amount' => 25000,
        'expense_date' => '2024-05-10',
    ]);

    $expense->documents()->create([
        'label' => 'Avis', 'file_path' => 'documents/avis.pdf', 'document_date' => '2024-05-10',
    ]);
}

function usageAppelIa(User $user, string $feature, string $status = 'ok', ?\DateTimeInterface $at = null): void
{
    AiUsageLog::create([
        'user_id' => $user->id, 'feature' => $feature, 'status' => $status,
        'prompt_tokens' => 10, 'completion_tokens' => 5, 'duration_ms' => 100,
        'created_at' => $at ?? now(),
    ]);
}

/** Un compte réel complet + le même jeu de données sur deux comptes de démonstration. */
function usageJeuDeDonnees(): User
{
    $reel = User::factory()->create(['email' => 'reel@example.test']);
    $bacASable = User::factory()->create(['email' => 'bac@example.test', 'is_demo' => true]);
    $demoFixe = User::factory()->create(['email' => 'demo@openlmnp.fr', 'is_demo' => false]);

    foreach ([$reel, $bacASable, $demoFixe] as $user) {
        $bien = usageBien($user);
        usageJustificatif($bien);
        FiscalYear::create(['user_id' => $user->id, 'year' => 2025, 'tax_return_generated_at' => now()->subDays(3)]);
        FiscalYear::create(['user_id' => $user->id, 'year' => 2024, 'tax_return_generated_at' => now()->subDays(200)]);
        FiscalYear::create(['user_id' => $user->id, 'year' => 2023]);
        usageAppelIa($user, 'documents');
        usageAppelIa($user, 'chat');
        usageAppelIa($user, 'documents', 'error');
        $user->createToken('jeton');
    }

    // Hors fenêtre de 30 jours, et une fonction inconnue.
    usageAppelIa($reel, 'chat', 'ok', now()->subDays(45));
    usageAppelIa($reel, 'key_oauth');
    usageAppelIa($reel, 'quota_refused', 'quota');

    // Jeton expiré : ne compte pas.
    $expire = $reel->createToken('vieux');
    $expire->accessToken->forceFill(['expires_at' => now()->subDay()])->save();

    return $reel;
}

it('sends aggregated usage counters, demo accounts excluded', function () {
    usageJeuDeDonnees();
    Http::fake();

    $this->artisan('app:instance-checkin')->assertSuccessful();

    Http::assertSent(function ($request) {
        $usage = $request['usage'];

        return $usage === [
            'ai_enabled' => false,
            'ai_key_source' => 'none',
            'ai_calls_30d' => ['documents' => 1, 'chat' => 1, 'chat_tool' => 0, 'other' => 1],
            'ai_errors_30d' => 1,
            'users' => 1,
            'linked_dossiers' => 0,
            'properties' => 1,
            'fiscal_years_with_liasse' => 2,
            'liasses_30d' => 1,
            'documents' => 1,
            'mcp_tokens' => 1,
        ];
    });
});

it('sends zero counters on an empty instance', function () {
    Http::fake();

    $this->artisan('app:instance-checkin')->assertSuccessful();

    Http::assertSent(fn ($request) => $request['usage']['users'] === 0
        && $request['usage']['properties'] === 0
        && $request['usage']['documents'] === 0
        && $request['usage']['ai_calls_30d'] === ['documents' => 0, 'chat' => 0, 'chat_tool' => 0, 'other' => 0]);
});

it('never sends a name, an address, an e-mail or an amount', function () {
    usageJeuDeDonnees();
    Http::fake();

    $this->artisan('app:instance-checkin')->assertSuccessful();

    Http::assertSent(function ($request) {
        $body = $request->body();

        foreach (['reel@example.test', 'demo@openlmnp.fr', 'Studio Confidentiel', 'rue Secrète', 'Lyon', '69003', '25000', '20000000', 'Assurance', 'avis.pdf'] as $secret) {
            if (str_contains($body, $secret) || str_contains($body, json_encode($secret))) {
                return false;
            }
        }

        // Seulement des booléens, des entiers, une chaîne d'une liste fermée et
        // un objet d'entiers.
        foreach ($request['usage'] as $key => $value) {
            $ok = match (true) {
                $key === 'ai_key_source' => in_array($value, ['none', 'instance', 'users'], true),
                $key === 'ai_calls_30d' => array_filter($value, 'is_int') === $value,
                default => is_int($value) || is_bool($value),
            };
            if (! $ok) {
                return false;
            }
        }

        return true;
    });
});

it('reports where the AI key comes from without revealing it', function () {
    $user = User::factory()->create();
    $collect = fn () => (new InstanceUsageService())->collect();

    config(['ai.enabled' => true, 'ai.api_key' => 'sk-or-v1-cle-instance-secrete']);
    expect($collect()['ai_key_source'])->toBe('instance')
        ->and(json_encode($collect()))->not->toContain('sk-or-v1');

    config(['ai.api_key' => null]);
    expect($collect()['ai_key_source'])->toBe('none');

    $user->forceFill(['ai_api_key' => 'sk-or-v1-cle-utilisateur'])->save();
    expect($collect()['ai_key_source'])->toBe('users')
        ->and($collect()['ai_enabled'])->toBeTrue();

    config(['ai.allow_user_keys' => false]);
    expect($collect()['ai_key_source'])->toBe('none');

    // Clé d'un compte de démonstration : ne compte pas.
    config(['ai.allow_user_keys' => true]);
    $user->forceFill(['ai_api_key' => null])->save();
    User::factory()->create(['is_demo' => true, 'ai_api_key' => 'sk-or-v1-demo']);
    expect($collect()['ai_key_source'])->toBe('none');
});

it('counts linked dossiers apart from accounts', function () {
    User::factory()->create();
    User::factory()->create(['is_linked_dossier' => true]);

    $usage = (new InstanceUsageService())->collect();

    expect($usage['users'])->toBe(1)->and($usage['linked_dossiers'])->toBe(1);
});

it('sends nothing at all, counters included, when telemetry is disabled', function () {
    usageJeuDeDonnees();
    Http::fake();
    config(['services.telemetry.enabled' => false]);

    $this->artisan('app:instance-checkin')->assertSuccessful();

    Http::assertNothingSent();
});

it('drops only the counters whose table is missing and still checks in', function () {
    usageJeuDeDonnees();
    Schema::drop('ai_usage_logs');
    Schema::drop('documents');
    Http::fake();

    $this->artisan('app:instance-checkin')->assertSuccessful();

    Http::assertSent(function ($request) {
        $usage = $request['usage'];

        return ! empty($request['instance_id'])
            && ! array_key_exists('ai_calls_30d', $usage)
            && ! array_key_exists('ai_errors_30d', $usage)
            && ! array_key_exists('documents', $usage)
            && $usage['users'] === 1
            && $usage['properties'] === 1;
    });
});

it('omits the usage key when every counter fails', function () {
    $service = Mockery::mock(InstanceUsageService::class);
    $service->shouldReceive('collect')->andReturn([]);
    app()->instance(InstanceUsageService::class, $service);
    Http::fake();

    $this->artisan('app:instance-checkin')->assertSuccessful();

    Http::assertSent(fn ($request) => ! empty($request['instance_id']) && ! isset($request['usage']));
});
