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
        Schema::create('restaurant_tables', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('numero')->unique();
            $table->unsignedInteger('capacite');
            $table->enum('statut', ['libre', 'occupee'])->default('libre');
            $table->timestamps();
        });
    }

    /**
     * Supprime la table des tables du restaurant.
     */
    public function down(): void
    {
        Schema::dropIfExists('restaurant_tables');
    }
};
