<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Espace client : comptes des clients (séparés des comptes du personnel), actualités de chantier avec photos,
 * documents et projets visibles du client, conversation « client » d'un projet dans la messagerie.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Compte d'un contact du client : il ne voit que les projets de son client (tiers)
        Schema::create('comptes_clients', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tiers_id')->constrained('tiers')->cascadeOnDelete();
            $t->string('name');
            $t->string('email')->unique();
            $t->string('telephone', 30)->nullable();
            $t->string('password')->nullable();               // vide tant que l'invitation n'est pas acceptée
            $t->boolean('actif')->default(true);
            $t->unsignedTinyInteger('echecs')->default(0);
            $t->dateTime('verrou_jusqua')->nullable();
            $t->char('jeton', 64)->nullable()->unique();      // empreinte du lien d'invitation ou de nouveau mot de passe
            $t->dateTime('jeton_expire')->nullable();
            $t->dateTime('active_le')->nullable();            // invitation acceptée
            $t->dateTime('derniere_connexion')->nullable();
            $t->dateTime('confidentialite_acceptee_le')->nullable();
            $t->boolean('notifications_email')->default(true);
            $t->boolean('notifications_push')->default(true);
            $t->foreignId('invite_par')->nullable()->constrained('users')->nullOnDelete();
            $t->rememberToken();
            $t->timestamps();
        });

        // Actualité de chantier publiée par l'équipe : un texte et des photos
        Schema::create('actualites', function (Blueprint $t) {
            $t->id();
            $t->foreignId('projet_id')->constrained('projets')->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->text('texte');
            $t->timestamps();
            $t->index(['projet_id', 'id']);
        });
        Schema::create('actualite_photos', function (Blueprint $t) {
            $t->id();
            $t->foreignId('actualite_id')->constrained('actualites')->cascadeOnDelete();
            $t->string('fichier');
            $t->string('nom', 190)->nullable();
        });

        Schema::table('projets', function (Blueprint $t) {
            $t->boolean('visible_client')->default(true);    // décoché : le projet n'apparaît pas dans l'espace client
        });
        Schema::table('documents', function (Blueprint $t) {
            $t->boolean('visible_client')->default(false);   // coché : le client peut l'ouvrir
        });

        // Échanges client ↔ équipe : une conversation « client » par projet
        Schema::table('conversations', function (Blueprint $t) {
            $t->foreignId('projet_id')->nullable()->index();
        });
        Schema::create('conversation_clients', function (Blueprint $t) {
            $t->id();
            $t->foreignId('conversation_id')->constrained('conversations')->cascadeOnDelete();
            $t->foreignId('compte_client_id')->constrained('comptes_clients')->cascadeOnDelete();
            $t->unsignedBigInteger('dernier_lu_id')->default(0);
            $t->timestamps();
            $t->unique(['conversation_id', 'compte_client_id']);
        });
        Schema::table('messages', function (Blueprint $t) {
            $t->foreignId('user_id')->nullable()->change();
            $t->foreignId('compte_client_id')->nullable()->index();   // message écrit par le client
        });

        // Notifications push des téléphones des clients
        Schema::table('appareils_push', function (Blueprint $t) {
            $t->foreignId('user_id')->nullable()->change();
            $t->foreignId('compte_client_id')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('appareils_push', fn (Blueprint $t) => $t->dropColumn('compte_client_id'));
        Schema::table('messages', fn (Blueprint $t) => $t->dropColumn('compte_client_id'));
        Schema::dropIfExists('conversation_clients');
        Schema::table('conversations', fn (Blueprint $t) => $t->dropColumn('projet_id'));
        Schema::table('documents', fn (Blueprint $t) => $t->dropColumn('visible_client'));
        Schema::table('projets', fn (Blueprint $t) => $t->dropColumn('visible_client'));
        Schema::dropIfExists('actualite_photos');
        Schema::dropIfExists('actualites');
        Schema::dropIfExists('comptes_clients');
    }
};
