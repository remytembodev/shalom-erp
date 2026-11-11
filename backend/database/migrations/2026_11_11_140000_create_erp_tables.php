<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->string('role')->default('commercial');
            $t->boolean('actif')->default(true);
            $t->unsignedTinyInteger('echecs')->default(0);
            $t->dateTime('verrou_jusqua')->nullable();
        });

        Schema::create('parametres', function (Blueprint $t) {
            $t->string('cle')->primary();
            $t->text('valeur')->nullable();
        });

        Schema::create('journal', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable();
            $t->string('action');
            $t->string('entite')->nullable();
            $t->unsignedBigInteger('entite_id')->nullable();
            $t->string('detail', 500)->nullable();
            $t->dateTime('created_at');
        });

        // --- Prospects ---
        Schema::create('tiers', function (Blueprint $t) {
            $t->id();
            $t->string('type')->default('prospect')->index(); // prospect, client, fournisseur
            $t->string('nom');
            $t->string('contact')->nullable();
            $t->string('telephone')->nullable();
            $t->string('email')->nullable();
            $t->string('adresse')->nullable();
            $t->string('secteur')->nullable();
            $t->string('origine')->nullable();
            $t->foreignId('commercial_id')->nullable()->constrained('users');
            $t->timestamps();
        });

        Schema::create('opportunites', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tiers_id')->constrained('tiers');
            $t->string('titre');
            $t->string('service')->nullable();
            $t->decimal('montant', 15, 2)->default(0);
            $t->string('devise', 3)->default('USD');
            $t->unsignedTinyInteger('probabilite')->default(50);
            $t->string('etape')->default('Nouveau')->index();
            $t->date('date_prevue')->nullable();
            $t->string('motif_perte')->nullable();
            $t->foreignId('commercial_id')->nullable()->constrained('users');
            $t->date('clos_le')->nullable();
            $t->timestamps();
        });

        Schema::create('interactions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tiers_id')->constrained('tiers');
            $t->string('type');
            $t->date('date');
            $t->text('compte_rendu')->nullable();
            $t->foreignId('user_id')->nullable();
            $t->timestamps();
        });

        Schema::create('relances', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tiers_id')->constrained('tiers');
            $t->string('libelle');
            $t->date('echeance');
            $t->boolean('fait')->default(false);
            $t->foreignId('user_id')->nullable();
            $t->timestamps();
        });

        Schema::create('services', function (Blueprint $t) {
            $t->id();
            $t->string('nom');
            $t->decimal('prix', 15, 2)->default(0);
            $t->string('devise', 3)->default('USD');
        });

        Schema::create('devis', function (Blueprint $t) {
            $t->id();
            $t->string('numero')->unique();
            $t->foreignId('opportunite_id')->nullable();
            $t->foreignId('tiers_id')->constrained('tiers');
            $t->date('date');
            $t->string('devise', 3);
            $t->decimal('remise_pct', 5, 2)->default(0);
            $t->decimal('taxe_pct', 5, 2)->default(0);
            $t->string('statut')->default('Brouillon');
            $t->decimal('total', 15, 2)->default(0);
            $t->timestamps();
        });

        Schema::create('devis_lignes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('devis_id')->constrained('devis')->cascadeOnDelete();
            $t->string('designation');
            $t->decimal('quantite', 12, 2)->default(1);
            $t->decimal('prix', 15, 2)->default(0);
        });

        // --- Trésorerie ---
        Schema::create('comptes', function (Blueprint $t) {
            $t->id();
            $t->string('nom');
            $t->string('type'); // caisse, banque, mobile_money
            $t->string('devise', 3);
            $t->decimal('solde_initial', 15, 2)->default(0);
            $t->decimal('seuil', 15, 2)->nullable();
        });

        Schema::create('taux', function (Blueprint $t) {
            $t->date('date')->primary();
            $t->decimal('usd_cdf', 12, 2);
        });

        Schema::create('categories', function (Blueprint $t) {
            $t->id();
            $t->string('nom');
            $t->string('sens'); // recette, depense
        });

        Schema::create('factures', function (Blueprint $t) {
            $t->id();
            $t->string('numero')->unique();
            $t->foreignId('tiers_id')->constrained('tiers');
            $t->foreignId('projet_id')->nullable();
            $t->foreignId('devis_id')->nullable();
            $t->foreignId('jalon_id')->nullable();
            $t->date('date');
            $t->date('echeance');
            $t->string('devise', 3);
            $t->decimal('taxe_pct', 5, 2)->default(0);
            $t->decimal('total', 15, 2)->default(0);
            $t->boolean('annulee')->default(false);
            $t->timestamps();
        });

        Schema::create('facture_lignes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('facture_id')->constrained('factures')->cascadeOnDelete();
            $t->string('designation');
            $t->decimal('quantite', 12, 2)->default(1);
            $t->decimal('prix', 15, 2)->default(0);
        });

        Schema::create('dettes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tiers_id')->nullable();
            $t->string('libelle');
            $t->decimal('montant', 15, 2);
            $t->string('devise', 3);
            $t->date('echeance');
            $t->boolean('payee')->default(false);
            $t->foreignId('projet_id')->nullable();
            $t->timestamps();
        });

        Schema::create('operations', function (Blueprint $t) {
            $t->id();
            $t->date('date')->index();
            $t->foreignId('compte_id')->constrained('comptes');
            $t->string('sens'); // entree, sortie
            $t->decimal('montant', 15, 2);
            $t->decimal('montant_usd', 15, 2);
            $t->foreignId('categorie_id')->nullable();
            $t->foreignId('tiers_id')->nullable();
            $t->string('mode')->nullable();
            $t->foreignId('projet_id')->nullable()->index();
            $t->string('poste')->nullable();
            $t->foreignId('facture_id')->nullable()->index();
            $t->decimal('montant_facture', 15, 2)->nullable();
            $t->foreignId('dette_id')->nullable();
            $t->string('libelle')->nullable();
            $t->string('justificatif')->nullable();
            $t->unsignedBigInteger('transfert_id')->nullable();
            $t->unsignedBigInteger('annule_de')->nullable();
            $t->boolean('annulee')->default(false);
            $t->foreignId('user_id')->nullable();
            $t->timestamps();
        });

        Schema::create('demandes', function (Blueprint $t) {
            $t->id();
            $t->date('date');
            $t->foreignId('demandeur_id')->constrained('users');
            $t->decimal('montant', 15, 2);
            $t->string('devise', 3);
            $t->foreignId('categorie_id')->nullable();
            $t->foreignId('projet_id')->nullable();
            $t->string('poste')->nullable();
            $t->string('motif');
            $t->string('statut')->default('En attente')->index(); // En attente, Approuvée, Rejetée, Payée
            $t->foreignId('valideur_id')->nullable();
            $t->foreignId('operation_id')->nullable();
            $t->timestamps();
        });

        Schema::create('clotures', function (Blueprint $t) {
            $t->id();
            $t->foreignId('compte_id')->constrained('comptes');
            $t->date('date');
            $t->decimal('theorique', 15, 2);
            $t->decimal('compte_reel', 15, 2);
            $t->decimal('ecart', 15, 2);
            $t->string('justification')->nullable();
            $t->foreignId('user_id')->nullable();
            $t->timestamps();
        });

        Schema::create('charges', function (Blueprint $t) {
            $t->id();
            $t->string('libelle');
            $t->decimal('montant', 15, 2);
            $t->string('devise', 3);
            $t->boolean('actif')->default(true);
        });

        // --- Projets ---
        Schema::create('projets', function (Blueprint $t) {
            $t->id();
            $t->string('nom');
            $t->foreignId('tiers_id')->nullable()->constrained('tiers');
            $t->text('description')->nullable();
            $t->foreignId('chef_id')->nullable()->constrained('users');
            $t->date('debut')->nullable();
            $t->date('fin')->nullable();
            $t->decimal('montant', 15, 2)->default(0);
            $t->string('devise', 3)->default('USD');
            $t->string('statut')->default('En préparation')->index();
            $t->foreignId('opportunite_id')->nullable();
            $t->foreignId('devis_id')->nullable();
            $t->timestamps();
        });

        Schema::create('phases', function (Blueprint $t) {
            $t->id();
            $t->foreignId('projet_id')->constrained('projets')->cascadeOnDelete();
            $t->string('nom');
        });

        Schema::create('taches', function (Blueprint $t) {
            $t->id();
            $t->foreignId('projet_id')->constrained('projets')->cascadeOnDelete();
            $t->foreignId('phase_id')->nullable();
            $t->string('titre');
            $t->foreignId('responsable_id')->nullable()->constrained('users');
            $t->date('echeance')->nullable();
            $t->string('priorite')->default('Normale');
            $t->string('statut')->default('À faire');
            $t->timestamps();
        });

        Schema::create('jalons', function (Blueprint $t) {
            $t->id();
            $t->foreignId('projet_id')->constrained('projets')->cascadeOnDelete();
            $t->string('nom');
            $t->date('echeance')->nullable();
            $t->decimal('montant', 15, 2)->default(0);
            $t->boolean('atteint')->default(false);
            $t->foreignId('facture_id')->nullable();
        });

        Schema::create('budgets', function (Blueprint $t) {
            $t->id();
            $t->foreignId('projet_id')->constrained('projets')->cascadeOnDelete();
            $t->string('poste');
            $t->decimal('montant', 15, 2);
        });

        Schema::create('documents', function (Blueprint $t) {
            $t->id();
            $t->foreignId('projet_id')->nullable();
            $t->foreignId('tiers_id')->nullable();
            $t->string('nom');
            $t->string('fichier');
            $t->foreignId('user_id')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['documents', 'budgets', 'jalons', 'taches', 'phases', 'projets', 'charges', 'clotures', 'demandes', 'operations', 'dettes', 'facture_lignes', 'factures', 'categories', 'taux', 'comptes', 'devis_lignes', 'devis', 'services', 'relances', 'interactions', 'opportunites', 'tiers', 'journal', 'parametres'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['role', 'actif', 'echecs', 'verrou_jusqua']));
    }
};
