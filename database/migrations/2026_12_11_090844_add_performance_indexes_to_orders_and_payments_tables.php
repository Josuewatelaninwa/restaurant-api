<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Ajoute les index des requêtes fréquentes : file de la cuisine et liste des commandes
     * (statut puis date), statistiques et rapport du jour (date de création), rapport de caisse
     * et ventes (date de paiement).
     */
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->index(['statut', 'created_at']);
            $table->index('created_at');
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->index('paid_at');
        });
    }

    /**
     * Retire les index ajoutés.
     */
    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(['statut', 'created_at']);
            $table->dropIndex(['created_at']);
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->dropIndex(['paid_at']);
        });
    }
};
