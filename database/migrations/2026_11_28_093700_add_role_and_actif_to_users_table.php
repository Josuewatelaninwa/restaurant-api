<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Applique la migration.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->enum('role', ['admin', 'serveur', 'cuisinier', 'caissier'])->default('serveur');
            $table->boolean('actif')->default(true);
        });
    }

    /**
     * Annule l'ajout du rôle et de l'état du compte.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['role', 'actif']);
        });
    }
};
