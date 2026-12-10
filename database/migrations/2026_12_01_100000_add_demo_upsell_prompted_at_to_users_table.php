<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Date à laquelle la proposition d'abonnement a été montrée à un bac à sable de
 * démonstration (App\Livewire\DemoUpsellPrompt). Une seule fois par bac à sable : la
 * colonne disparaît avec le compte à la purge, et un compte promu en vrai compte ne la
 * revoit jamais puisqu'il cesse d'être `is_demo`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('demo_upsell_prompted_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('demo_upsell_prompted_at');
        });
    }
};
