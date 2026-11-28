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
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained();
            $table->decimal('montant', 10, 2);
            $table->enum('mode', ['especes', 'carte', 'mobile_money']);
            $table->foreignId('caissier_id')->constrained('users');
            $table->timestamp('paid_at');
            $table->timestamps();
        });
    }

    /**
     * Supprime la table des paiements.
     */
    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
