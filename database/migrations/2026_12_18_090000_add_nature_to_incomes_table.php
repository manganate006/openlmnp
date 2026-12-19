<?php

use App\Models\Income;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Nature de la recette (OP 3221) : `rent` (loyer, défaut) ou `private_use` (avantage en
 * nature de l'art. 38 du CGI — occupation personnelle d'un bien inscrit au bilan,
 * BOI-BIC-CHAMP-40-20 § 59 ; CE 16/04/1980 n° 10828).
 *
 * Colonne SIMPLE (`string`, pas `enum`) : une nouvelle valeur ne demandera jamais de
 * reconstruire la table sous SQLite (voir la migration qui a ajouté `source` à son
 * contraire, 2026-12-04, pour ce que ça coûte avec un `enum`/CHECK). `default('rent')`
 * ne modifie aucune donnée existante au sens métier : toute recette déjà saisie EST un
 * loyer, c'est la valeur qu'elle aurait reçue si la colonne avait existé depuis le début.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('incomes', function (Blueprint $table) {
            $table->string('nature', 20)->default(Income::NATURE_RENT)->after('lease_id');
        });
    }

    public function down(): void
    {
        Schema::table('incomes', function (Blueprint $table) {
            $table->dropColumn('nature');
        });
    }
};
