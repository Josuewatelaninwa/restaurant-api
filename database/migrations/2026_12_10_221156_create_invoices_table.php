<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Crée les factures et le compteur annuel qui leur attribue un numéro séquentiel.
     *
     * Le compteur ne redescend jamais : un numéro attribué n'est donc jamais réutilisé.
     * Une commande a au plus une facture, et une commande facturée ne peut pas être supprimée.
     */
    public function up(): void
    {
        Schema::create('invoice_counters', function (Blueprint $table) {
            $table->unsignedSmallInteger('annee')->primary();
            $table->unsignedInteger('dernier_numero')->default(0);
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->unique()->constrained();
            $table->string('numero', 20)->unique();
            $table->timestamp('issued_at');
            $table->timestamps();
        });
    }

    /**
     * Supprime les factures et leur compteur.
     */
    public function down(): void
    {
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('invoice_counters');
    }
};
