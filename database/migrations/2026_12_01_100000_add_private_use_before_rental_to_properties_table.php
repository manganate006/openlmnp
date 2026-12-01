<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bien occupé à titre privé avant sa mise en location (issue #27) : les intérêts,
 * l'assurance emprunteur et la fraction des frais d'emprunt de la période privée ne
 * sont pas des charges de l'activité. `false` par défaut = aucune borne, comportement
 * inchangé pour tous les dossiers existants — et c'est voulu : un bien acheté POUR être
 * loué garde ses intérêts intercalaires (travaux avant la première location) déductibles.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('properties', function (Blueprint $table) {
            $table->boolean('private_use_before_rental')->default(false)->after('activity_start_date');
        });
    }

    public function down(): void
    {
        Schema::table('properties', function (Blueprint $table) {
            $table->dropColumn('private_use_before_rental');
        });
    }
};
