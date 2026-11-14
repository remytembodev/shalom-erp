<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Droits par profil, modifiables par l'administrateur. Une ligne absente = valeur par défaut du code. */
    public function up(): void
    {
        Schema::create('permissions', function (Blueprint $t) {
            $t->id();
            $t->string('role', 30);
            $t->string('module', 40);
            $t->string('niveau', 20);            // aucun | lecture | ecriture | oui
            $t->string('portee', 20)->nullable(); // miens | service | tout
            $t->timestamps();
            $t->unique(['role', 'module']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('permissions');
    }
};
