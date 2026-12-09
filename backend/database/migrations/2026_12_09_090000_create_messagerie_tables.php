<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Messagerie interne : un canal « Annonces » pour tout le monde (la direction publie, chacun répond sous l'annonce),
 * des conversations privées à deux et des groupes d'équipe créés par la direction.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('conversations', function (Blueprint $t) {
            $t->id();
            $t->string('type', 10);                          // annonces, prive, groupe
            $t->string('nom', 120)->nullable();             // nom du groupe ; vide pour une conversation privée
            $t->string('cle', 40)->nullable()->unique();    // « annonces » ou « prive:3-8 » : empêche les doublons
            $t->foreignId('auteur_id')->nullable()->constrained('users')->nullOnDelete();
            $t->dateTime('dernier_message_le')->nullable()->index();
            $t->timestamps();
        });

        Schema::create('conversation_membres', function (Blueprint $t) {
            $t->id();
            $t->foreignId('conversation_id')->constrained('conversations')->cascadeOnDelete();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->unsignedBigInteger('dernier_lu_id')->default(0); // dernier message lu par ce membre
            $t->timestamps();
            $t->unique(['conversation_id', 'user_id']);
            $t->index('user_id');
        });

        Schema::create('messages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('conversation_id')->constrained('conversations')->cascadeOnDelete();
            $t->foreignId('user_id')->constrained('users');
            $t->foreignId('parent_id')->nullable()->constrained('messages')->cascadeOnDelete(); // réponse sous une annonce
            $t->text('texte')->nullable();
            $t->string('lien', 190)->nullable();            // fiche de l'application : /projets/12
            $t->string('lien_titre', 190)->nullable();
            $t->string('fichier')->nullable();              // pièce jointe sur le disque privé
            $t->string('fichier_nom', 190)->nullable();
            $t->string('fichier_type', 100)->nullable();
            $t->unsignedInteger('fichier_taille')->nullable();
            $t->dateTime('supprime_le')->nullable();
            $t->timestamps();
            $t->index(['conversation_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('messages');
        Schema::dropIfExists('conversation_membres');
        Schema::dropIfExists('conversations');
    }
};
