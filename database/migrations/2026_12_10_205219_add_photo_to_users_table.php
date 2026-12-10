<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Ajoute le chemin de la photo de profil, relatif au disque public (par exemple users/abc.jpg).
     *
     * La colonne reste vide tant que le compte n'a pas de photo.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('photo')->nullable()->after('actif');
        });
    }

    /**
     * Retire le chemin de la photo de profil.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('photo');
        });
    }
};
