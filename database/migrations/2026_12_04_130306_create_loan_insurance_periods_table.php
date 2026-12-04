<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Délégation d'assurance EN COURS DE PRÊT (OP 3010) : jusqu'ici, `loans.insurance_monthly` /
 * `insurance_type` / `insurance_rate` étaient un montant unique pour toute la durée du prêt.
 *
 * Cette table ne porte que les CHANGEMENTS après le premier jour : l'assurance initiale
 * (celle de la mise en place de l'emprunt) reste sur les trois colonnes de `loans`, inchangées
 * en sens — une seule période dans `loan_insurance_periods` dit « à partir de telle date, voici
 * la nouvelle assurance », pas « voici toute l'histoire ». `LoanService::generateSchedule()`
 * reconstitue la ligne du temps : les colonnes de `loans` à partir de `start_date`, puis chaque
 * période à partir de sa `effective_date`, dans l'ordre.
 *
 * Mêmes types que les colonnes homologues de `loans` (`insurance_type` varchar(10),
 * `insurance_rate` decimal(5,4)) : une période n'est qu'un changement ponctuel des mêmes
 * réglages, pas une structure différente.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('loan_insurance_periods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('loan_id')->constrained()->cascadeOnDelete();
            $table->date('effective_date');
            $table->string('insurance_type', 10)->default('fixed');
            $table->unsignedBigInteger('insurance_monthly')->default(0); // centimes
            $table->decimal('insurance_rate', 5, 4)->default(0);
            $table->timestamps();

            $table->unique(['loan_id', 'effective_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('loan_insurance_periods');
    }
};
