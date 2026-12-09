<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Historique des notifications reçues par chaque utilisateur (« Pour vous » sous la cloche, web et mobile).
 * Chaque événement qui le concerne y est inscrit, en plus de l'e-mail et de la notification du téléphone.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('avis', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->string('titre', 190);
            $t->string('texte', 500)->nullable();
            $t->string('lien', 250)->nullable();   // chemin de la page concernée (/taches/12…)
            $t->foreignId('auteur_id')->nullable()->constrained('users')->nullOnDelete();
            $t->dateTime('lu_le')->nullable();
            $t->timestamps();
            $t->index(['user_id', 'lu_le']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('avis');
    }
};
