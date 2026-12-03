<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Crée la table des appels envoyés depuis le QR code d'une table : appel d'un serveur
     * ou demande d'addition.
     */
    public function up(): void
    {
        Schema::create('service_calls', function (Blueprint $table) {
            $table->id();
            $table->foreignId('restaurant_table_id')->constrained('restaurant_tables')->cascadeOnDelete();
            $table->enum('type', ['serveur', 'addition']);
            $table->enum('statut', ['en_attente', 'traite'])->default('en_attente');
            $table->foreignId('traite_par_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('traite_at')->nullable();
            $table->timestamps();

            $table->index(['statut', 'created_at']);
        });
    }

    /**
     * Supprime la table des appels.
     */
    public function down(): void
    {
        Schema::dropIfExists('service_calls');
    }
};
