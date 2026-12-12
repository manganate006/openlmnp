<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Dernière version dont l'utilisateur a vu les nouveautés (issue #30). Lue par la fenêtre
 * « Quoi de neuf » affichée à la première connexion après une mise à jour.
 *
 * Distincte de `whats_new_dismissed_version`, qui mémorise la fermeture de la carte
 * « Nouveauté » de la page Nouveautés : les deux ne se ferment pas au même endroit.
 *
 * `null` = jamais relevée : la fenêtre s'initialise alors en silence sur la version
 * installée, sans rien afficher (un nouveau compte n'a rien « manqué »).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('last_seen_version')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('last_seen_version');
        });
    }
};
