<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Ajoute le jeton secret des QR codes et en attribue un à chaque table existante.
     */
    public function up(): void
    {
        Schema::table('restaurant_tables', function (Blueprint $table) {
            $table->string('qr_token', 64)->nullable()->unique();
        });

        DB::table('restaurant_tables')
            ->whereNull('qr_token')
            ->eachById(function (object $restaurantTable): void {
                DB::table('restaurant_tables')
                    ->where('id', $restaurantTable->id)
                    ->update(['qr_token' => Str::random(40)]);
            });

        Schema::table('restaurant_tables', function (Blueprint $table) {
            $table->string('qr_token', 64)->nullable(false)->change();
        });
    }

    /**
     * Supprime le jeton des QR codes : les QR codes déjà imprimés cessent alors de fonctionner.
     */
    public function down(): void
    {
        Schema::table('restaurant_tables', function (Blueprint $table) {
            $table->dropUnique(['qr_token']);
            $table->dropColumn('qr_token');
        });
    }
};
