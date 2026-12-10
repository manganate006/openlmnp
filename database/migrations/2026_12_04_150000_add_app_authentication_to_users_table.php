<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Double authentification (app TOTP), OP #1180 — Filament 5 fournit nativement le
 * mécanisme (`Filament\Auth\MultiFactor\App\AppAuthentication`) : seules ces deux
 * colonnes de stockage manquaient, portées par `App\Models\User` via les contrats
 * `HasAppAuthentication`/`HasAppAuthenticationRecovery`.
 *
 * `app_authentication_secret` : le secret TOTP (base32) en clair côté Google2FA,
 * chiffré au repos par `APP_KEY` (cast `encrypted`, même patron que `ai_api_key`) —
 * jamais exposé par `attributesToArray()` (#[Hidden]).
 * `app_authentication_recovery_codes` : les codes de récupération ne sont PAS
 * stockés en clair ni chiffrés ici — Filament les hache un par un (`Hash::make()`,
 * patron bcrypt du mot de passe) avant l'appel à `saveAppAuthenticationRecoveryCodes()`
 * ; la colonne ne porte donc qu'un tableau JSON de hachages, cast `array` suffit.
 *
 * Ni l'une ni l'autre ne figurent dans `#[Fillable]` de `User` : posées UNIQUEMENT
 * par ces deux méthodes (appelées par les actions Filament elles-mêmes), jamais par
 * un `update()` de formulaire — même principe que `is_admin`/`is_linked_dossier`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->text('app_authentication_secret')->nullable()->after('loan_fees_spread_from');
            $table->text('app_authentication_recovery_codes')->nullable()->after('app_authentication_secret');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['app_authentication_secret', 'app_authentication_recovery_codes']);
        });
    }
};
