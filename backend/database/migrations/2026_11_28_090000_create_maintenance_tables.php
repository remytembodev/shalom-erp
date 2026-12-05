<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Module Maintenance et SAV : contrats de maintenance (visites préventives), parc d'équipements installés chez
 * les clients, interventions (visites et dépannages) avec bon d'intervention signé par le client.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contrats_maintenance', function (Blueprint $t) {
            $t->id();
            $t->string('reference', 20)->unique();
            $t->foreignId('tiers_id')->constrained('tiers');
            $t->string('objet');
            $t->unsignedTinyInteger('periodicite_mois');            // 1, 3, 6 ou 12
            $t->decimal('montant', 15, 2)->default(0);              // montant facturé par période
            $t->string('devise', 3)->default('USD');
            $t->date('date_debut');
            $t->date('date_fin')->nullable();
            $t->date('prochaine_visite')->nullable();
            $t->foreignId('technicien_id')->nullable()->constrained('users')->nullOnDelete();
            $t->unsignedSmallInteger('delai_intervention_heures')->nullable(); // délai de dépannage promis
            $t->string('statut', 15)->default('Actif');
            $t->text('notes')->nullable();
            $t->timestamps();
            $t->index(['statut', 'prochaine_visite']);
        });

        Schema::create('equipements', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tiers_id')->constrained('tiers');
            $t->foreignId('contrat_id')->nullable()->constrained('contrats_maintenance')->nullOnDelete();
            $t->foreignId('projet_id')->nullable()->constrained('projets')->nullOnDelete();
            $t->foreignId('article_id')->nullable()->constrained('articles')->nullOnDelete();
            $t->string('designation');
            $t->string('marque', 80)->nullable();
            $t->string('modele', 80)->nullable();
            $t->string('numero_serie', 120)->nullable()->index();
            $t->string('emplacement', 190)->nullable();             // « Hall d'entrée », « Toit, côté parking »
            $t->date('date_pose')->nullable();
            $t->date('fin_garantie')->nullable();
            $t->string('statut', 15)->default('En service');
            $t->text('notes')->nullable();
            $t->timestamps();
        });

        Schema::create('interventions', function (Blueprint $t) {
            $t->id();
            $t->string('numero', 20)->unique();
            $t->string('type', 12);                                  // preventive | depannage
            $t->foreignId('tiers_id')->constrained('tiers');
            $t->foreignId('contrat_id')->nullable()->constrained('contrats_maintenance')->nullOnDelete();
            $t->foreignId('equipement_id')->nullable()->constrained('equipements')->nullOnDelete();
            $t->string('titre');
            $t->text('description')->nullable();
            $t->string('priorite', 10)->default('Normale');
            $t->string('statut', 15)->default('Nouvelle');
            $t->foreignId('technicien_id')->nullable()->constrained('users')->nullOnDelete();
            $t->dateTime('date_prevue')->nullable();
            $t->dateTime('debut_le')->nullable();
            $t->dateTime('terminee_le')->nullable();
            $t->text('rapport')->nullable();
            $t->boolean('couverte')->default(false);                 // sous contrat ou sous garantie : non facturée
            $t->string('signataire', 120)->nullable();
            $t->string('signature')->nullable();                     // image PNG sur le disque privé
            $t->dateTime('signee_le')->nullable();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['statut', 'technicien_id']);
            $t->index(['tiers_id', 'statut']);
        });

        Schema::table('documents', function (Blueprint $t) {
            $t->foreignId('intervention_id')->nullable()->after('tache_id')->index();
        });
        Schema::table('factures', function (Blueprint $t) {
            $t->foreignId('intervention_id')->nullable()->index();
            $t->foreignId('contrat_id')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('factures', fn (Blueprint $t) => $t->dropColumn(['intervention_id', 'contrat_id']));
        Schema::table('documents', fn (Blueprint $t) => $t->dropColumn('intervention_id'));
        Schema::dropIfExists('interventions');
        Schema::dropIfExists('equipements');
        Schema::dropIfExists('contrats_maintenance');
    }
};
