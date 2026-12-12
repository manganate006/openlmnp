<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Date de la 1re échéance d'un emprunt (issue #31). Quand elle tombe plus d'un mois
 * après le déblocage des fonds (`start_date`), la banque facture les intérêts de toute
 * cette 1re période, que le tableau théorique calculait jusqu'ici sur un mois seulement.
 *
 * Nullable : vide, la 1re échéance reste un mois après `start_date`, et le tableau de
 * tous les emprunts existants est inchangé.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('loans', function (Blueprint $table) {
            $table->date('first_payment_date')->nullable()->after('start_date');
        });
    }

    public function down(): void
    {
        Schema::table('loans', function (Blueprint $table) {
            $table->dropColumn('first_payment_date');
        });
    }
};
