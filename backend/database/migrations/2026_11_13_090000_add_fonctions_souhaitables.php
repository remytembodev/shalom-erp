<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('taches', function (Blueprint $t) {
            $t->date('debut')->nullable();
            $t->foreignId('depend_de')->nullable(); // tâche qui doit être terminée avant
        });
        Schema::create('commentaires', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tache_id')->constrained('taches')->cascadeOnDelete();
            $t->foreignId('user_id')->constrained('users');
            $t->text('texte');
            $t->timestamps();
        });
        Schema::create('temps', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tache_id')->constrained('taches')->cascadeOnDelete();
            $t->foreignId('user_id')->constrained('users');
            $t->date('date');
            $t->decimal('heures', 6, 2);
            $t->string('note')->nullable();
            $t->timestamps();
        });
        Schema::create('modeles', function (Blueprint $t) {
            $t->id();
            $t->string('nom');
            $t->json('contenu'); // phases, tâches (décalages en jours), budgets, jalons (en % du contrat)
            $t->timestamps();
        });
        Schema::table('operations', function (Blueprint $t) {
            $t->date('rapproche_le')->nullable();
        });
        Schema::create('releve_lignes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('compte_id')->constrained('comptes');
            $t->date('date');
            $t->string('libelle')->nullable();
            $t->decimal('montant', 15, 2); // positif = crédit, négatif = débit
            $t->foreignId('operation_id')->nullable();
            $t->timestamps();
        });
        Schema::create('previsions', function (Blueprint $t) {
            $t->id();
            $t->string('mois', 7); // AAAA-MM
            $t->foreignId('categorie_id')->constrained('categories');
            $t->decimal('montant_usd', 15, 2);
            $t->unique(['mois', 'categorie_id']);
        });
    }

    public function down(): void
    {
        foreach (['previsions', 'releve_lignes', 'modeles', 'temps', 'commentaires'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('operations', fn (Blueprint $t) => $t->dropColumn('rapproche_le'));
        Schema::table('taches', fn (Blueprint $t) => $t->dropColumn(['debut', 'depend_de']));
    }
};
