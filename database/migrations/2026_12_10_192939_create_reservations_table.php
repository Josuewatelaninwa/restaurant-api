<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Crée les réservations de table : demandées par les clients depuis le QR code
     * ou saisies par le personnel, la table étant attribuée par le personnel.
     *
     * date_heure est enregistrée à l'heure du restaurant (APP_TIMEZONE, Africa/Lubumbashi).
     */
    public function up(): void
    {
        Schema::create('reservations', function (Blueprint $table) {
            $table->id();
            $table->string('nom_client', 100);
            $table->string('telephone', 30);
            $table->dateTime('date_heure');
            $table->unsignedTinyInteger('nombre_personnes');
            $table->string('note', 255)->nullable();
            $table->foreignId('restaurant_table_id')->nullable()->constrained('restaurant_tables')->nullOnDelete();
            $table->enum('statut', ['demandee', 'confirmee', 'annulee', 'honoree'])->default('demandee');
            $table->enum('origine', ['qr', 'personnel']);
            $table->timestamps();

            $table->index(['statut', 'date_heure']);
            $table->index('date_heure');
        });
    }

    /**
     * Supprime les réservations.
     */
    public function down(): void
    {
        Schema::dropIfExists('reservations');
    }
};
