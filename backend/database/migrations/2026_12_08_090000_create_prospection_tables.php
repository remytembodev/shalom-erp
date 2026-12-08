<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Programme de prospection : pour chaque commercial et chaque mois, des objectifs chiffrés,
 * et des actions datées (visite, appel, rendez-vous…) réparties dans les semaines et les jours.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('prospection_programmes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained('users');  // le commercial
            $t->string('mois', 7);                             // AAAA-MM
            $t->unsignedSmallInteger('objectif_visites')->default(0);
            $t->unsignedSmallInteger('objectif_appels')->default(0);
            $t->unsignedSmallInteger('objectif_prospects')->default(0); // nouveaux prospects à enregistrer
            $t->text('orientations')->nullable();              // zones, secteurs, offres à pousser ce mois-ci
            $t->timestamps();
            $t->unique(['user_id', 'mois']);
        });

        Schema::create('prospection_actions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained('users');    // le commercial qui doit la faire
            $t->foreignId('auteur_id')->nullable()->constrained('users'); // qui l'a planifiée (lui-même ou la direction)
            $t->date('date');
            $t->string('heure', 5)->nullable();                // HH:MM, facultative
            $t->string('type', 30);
            $t->foreignId('tiers_id')->nullable()->constrained('tiers');
            $t->string('cible', 190)->nullable();              // entreprise, quartier ou zone quand ce n'est pas un prospect connu
            $t->string('objectif', 500)->nullable();
            $t->string('statut', 20)->default('Prévue');       // Prévue, Faite, Annulée
            $t->text('compte_rendu')->nullable();
            $t->dateTime('fait_le')->nullable();
            $t->unsignedTinyInteger('reports')->default(0);    // nombre de fois où elle a été déplacée
            $t->foreignId('interaction_id')->nullable()->constrained('interactions')->nullOnDelete();
            $t->timestamps();
            $t->index(['user_id', 'date']);
            $t->index(['date', 'statut']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('prospection_actions');
        Schema::dropIfExists('prospection_programmes');
    }
};
