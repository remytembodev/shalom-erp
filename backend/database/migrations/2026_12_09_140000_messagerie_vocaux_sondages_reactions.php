<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Messagerie, deuxième temps : messages vocaux, sondages et réactions.
 * - messages.genre : texte (avec ou sans pièce jointe), vocal, sondage ; messages.duree : durée d'un vocal en secondes.
 * - sondages / sondage_options / sondage_votes : une question, 2 à 10 réponses, un ou plusieurs choix par personne.
 * - message_reactions : 👍 ❤️ … posés par chacun sur un message.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('messages', function (Blueprint $t) {
            $t->string('genre', 10)->default('texte')->after('parent_id');
            $t->unsignedSmallInteger('duree')->nullable()->after('fichier_taille');
        });

        Schema::create('sondages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('message_id')->unique()->constrained('messages')->cascadeOnDelete();
            $t->string('question', 300);
            $t->boolean('multiple')->default(false);   // plusieurs réponses possibles par personne
            $t->dateTime('clos_le')->nullable();       // clos par son auteur : on ne vote plus
            $t->timestamps();
        });

        Schema::create('sondage_options', function (Blueprint $t) {
            $t->id();
            $t->foreignId('sondage_id')->constrained('sondages')->cascadeOnDelete();
            $t->string('libelle', 150);
            $t->unsignedTinyInteger('ordre')->default(0);
        });

        Schema::create('sondage_votes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('sondage_id')->constrained('sondages')->cascadeOnDelete();
            $t->foreignId('option_id')->constrained('sondage_options')->cascadeOnDelete();
            $t->foreignId('user_id')->constrained('users');
            $t->timestamps();
            $t->unique(['option_id', 'user_id']);
            $t->index(['sondage_id', 'user_id']);
        });

        Schema::create('message_reactions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('message_id')->constrained('messages')->cascadeOnDelete();
            $t->foreignId('user_id')->constrained('users');
            $t->string('emoji', 16);
            $t->timestamps();
            $t->unique(['message_id', 'user_id', 'emoji']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('message_reactions');
        Schema::dropIfExists('sondage_votes');
        Schema::dropIfExists('sondage_options');
        Schema::dropIfExists('sondages');
        Schema::table('messages', function (Blueprint $t) {
            $t->dropColumn(['genre', 'duree']);
        });
    }
};
