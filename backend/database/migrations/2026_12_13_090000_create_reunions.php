<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Salle de réunion en ligne (audio + partage d'écran) : une réunion, son organisateur, ses invités.
 * Le son et les écrans passent par le serveur de conférence LiveKit ; l'ERP ne garde que l'organisation.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reunions', function (Blueprint $t) {
            $t->id();
            $t->string('titre', 150);
            $t->text('description')->nullable();
            $t->foreignId('organisateur_id')->constrained('users')->cascadeOnDelete();
            $t->dateTime('debut');
            $t->unsignedSmallInteger('duree')->default(60);   // minutes prévues
            $t->string('salle', 64)->unique();                 // nom de la salle sur le serveur de conférence (non devinable)
            $t->dateTime('ouverte_le')->nullable();            // première personne entrée
            $t->dateTime('terminee_le')->nullable();
            $t->dateTime('annulee_le')->nullable();
            $t->timestamps();
            $t->index('debut');
        });
        Schema::create('reunion_user', function (Blueprint $t) {
            $t->foreignId('reunion_id')->constrained('reunions')->cascadeOnDelete();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->dateTime('rejoint_le')->nullable();            // dernière entrée dans la salle
            $t->primary(['reunion_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reunion_user');
        Schema::dropIfExists('reunions');
    }
};
