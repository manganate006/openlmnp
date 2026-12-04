<?php

use App\Models\Income;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Ajoute « loyer, location longue durée » (`lease_rent`) à `incomes.source` (OP 1174).
 *
 * `LeaseRentService::generate()` l'utilise désormais pour les loyers qu'il génère,
 * à la place de `direct` : un bail n'est plus confondu avec un paiement direct sans
 * plateforme ni contrat (discussion #15).
 *
 * ⚠️ `source` est un `enum` SQLite, implémenté par Laravel via une contrainte CHECK
 * (`varchar check ("source" in (...))`). Changer la liste de valeurs REBÂTIT la table
 * (SQLite ne sait pas altérer une contrainte en place) — mais, à la différence d'une
 * clé étrangère ajoutée à une table existante (voir la migration qui a posé
 * `lease_id` sans FK, précisément pour éviter cette reconstruction), le `->change()`
 * explicite sur CETTE colonne régénère sa définition complète depuis le `enum()`
 * déclaré ICI : le CHECK n'est donc PAS perdu, contrairement à une colonne laissée
 * de côté dans la même reconstruction (dont Laravel ne connaît que le type de base,
 * lu par PRAGMA, sans ses contraintes). Vérifié : `tests/Feature/LeaseTest.php`
 * (« keeps the source guard… ») reste vert après cette migration.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('incomes', function (Blueprint $table) {
            $table->enum('source', [
                Income::SOURCE_AIRBNB,
                Income::SOURCE_BOOKING,
                Income::SOURCE_ABRITEL,
                Income::SOURCE_DIRECT,
                Income::SOURCE_LEASE_RENT,
                Income::SOURCE_OTHER,
            ])->default(Income::SOURCE_AIRBNB)->change();
        });
    }

    public function down(): void
    {
        // Les recettes déjà en `lease_rent` retombent en `direct` (le comportement
        // d'avant cette migration) : le CHECK rétréci les rejetterait sinon.
        DB::table('incomes')->where('source', Income::SOURCE_LEASE_RENT)
            ->update(['source' => Income::SOURCE_DIRECT]);

        Schema::table('incomes', function (Blueprint $table) {
            $table->enum('source', [
                Income::SOURCE_AIRBNB,
                Income::SOURCE_BOOKING,
                Income::SOURCE_ABRITEL,
                Income::SOURCE_DIRECT,
                Income::SOURCE_OTHER,
            ])->default(Income::SOURCE_AIRBNB)->change();
        });
    }
};
