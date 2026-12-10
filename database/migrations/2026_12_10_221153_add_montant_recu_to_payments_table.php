<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Mémorise la somme remise par le client lors d'un paiement en espèces.
     *
     * La monnaie rendue (montant_recu - montant) peut ainsi être imprimée sur le ticket de caisse.
     * La colonne reste vide pour les autres modes et pour les paiements enregistrés avant cette migration.
     */
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->decimal('montant_recu', 10, 2)->nullable()->after('montant');
        });
    }

    /**
     * Retire la somme remise par le client.
     */
    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropColumn('montant_recu');
        });
    }
};
