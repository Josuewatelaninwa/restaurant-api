<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Ajoute la copie figée de tout ce que la facture affiche, enregistrée à sa première génération.
     *
     * La colonne reste vide seulement pour une facture émise avant cette migration :
     * sa copie est alors enregistrée à la génération suivante, puis ne change plus.
     */
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->json('contenu')->nullable()->after('issued_at');
        });
    }

    /**
     * Retire la copie figée des factures.
     */
    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropColumn('contenu');
        });
    }
};
