<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Requêtes déjà traitées (clé d'unicité envoyée par le mobile) : une saisie renvoyée après une coupure réseau
 * n'est pas enregistrée deux fois, la réponse d'origine est renvoyée. Lignes effacées au bout de 7 jours.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('requetes_traitees', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id');
            $t->string('cle', 100);
            $t->string('chemin', 255);
            $t->unsignedSmallInteger('statut')->nullable(); // vide tant que la requête est en cours de traitement
            $t->mediumText('reponse')->nullable();
            $t->dateTime('created_at')->index();
            $t->unique(['user_id', 'cle']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('requetes_traitees');
    }
};
