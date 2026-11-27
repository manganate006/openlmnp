<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Loueur affilié à la sécurité sociale des indépendants (OP 2941).
 *
 * `null` = déduit des recettes de courte durée (cas par défaut, voir
 * App\Support\SocialContributions) ; `true` / `false` = forcé par l'utilisateur.
 * Colonne additive et nullable : les exercices existants restent en mode automatique.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fiscal_years', function (Blueprint $table) {
            $table->boolean('social_contributions_override')->nullable()->after('fiscal_result');
        });
    }

    public function down(): void
    {
        Schema::table('fiscal_years', function (Blueprint $table) {
            $table->dropColumn('social_contributions_override');
        });
    }
};
