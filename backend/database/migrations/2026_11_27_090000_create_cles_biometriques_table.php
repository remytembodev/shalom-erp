<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Connexion mobile par empreinte digitale : chaque téléphone activé garde une clé secrète
 * protégée par sa biométrie ; le serveur n'en conserve que l'empreinte (sha256).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cles_biometriques', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->char('empreinte', 64)->unique();
            $t->string('appareil', 120)->nullable();
            $t->timestamp('derniere_utilisation')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cles_biometriques');
    }
};
