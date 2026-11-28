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
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->enum('type', ['sur_place', 'emporter']);
            $table->foreignId('restaurant_table_id')->nullable()->constrained('restaurant_tables');
            $table->foreignId('user_id')->constrained();
            $table->string('nom_client')->nullable();
            $table->enum('statut', ['en_attente', 'en_preparation', 'prete', 'servie', 'payee', 'annulee'])
                ->default('en_attente');
            $table->decimal('total', 10, 2)->default(0);
            $table->timestamps();
        });
    }

    /**
     * Supprime la table des commandes.
     */
    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
