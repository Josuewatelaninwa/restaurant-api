<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Prépare les commandes passées par QR code : serveur facultatif tant que la commande
     * n'est pas validée, statut « à valider », origine de la commande et date de confirmation.
     */
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->change();
            $table->enum('statut', ['a_valider', 'en_attente', 'en_preparation', 'prete', 'servie', 'payee', 'annulee'])
                ->default('en_attente')
                ->change();
            $table->enum('origine', ['serveur', 'qr'])->default('serveur');
            $table->timestamp('validated_at')->nullable();
        });

        DB::table('orders')->update(['validated_at' => DB::raw('created_at')]);
    }

    /**
     * Retire le statut « à valider » en annulant les commandes qui l'avaient encore.
     *
     * La colonne user_id reste facultative : une commande passée par QR code et refusée n'a
     * jamais eu de serveur, et la rendre obligatoire ferait échouer le retour en arrière.
     */
    public function down(): void
    {
        DB::table('orders')->where('statut', 'a_valider')->update(['statut' => 'annulee']);

        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['origine', 'validated_at']);
            $table->enum('statut', ['en_attente', 'en_preparation', 'prete', 'servie', 'payee', 'annulee'])
                ->default('en_attente')
                ->change();
        });
    }
};
