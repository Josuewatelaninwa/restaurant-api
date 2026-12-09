<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Mémorise la table dont le QR code a servi à passer la commande.
     *
     * Une commande QR à emporter n'occupe aucune table (restaurant_table_id reste vide),
     * mais elle doit compter dans la limite des commandes à valider de cette table et
     * apparaître dans « Vos commandes » sur la page du QR code.
     */
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->foreignId('qr_table_id')
                ->nullable()
                ->constrained('restaurant_tables')
                ->nullOnDelete();
        });

        DB::table('orders')
            ->where('origine', 'qr')
            ->update(['qr_table_id' => DB::raw('restaurant_table_id')]);
    }

    /**
     * Retire la table d'origine des commandes passées par QR code.
     */
    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('qr_table_id');
        });
    }
};
