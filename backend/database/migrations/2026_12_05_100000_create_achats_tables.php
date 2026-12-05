<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Achats et fournisseurs : bons de commande (lignes en nombre libre), réceptions (entrée en stock des articles suivis)
 * et factures fournisseur (chacune crée la dette à payer dans l'échéancier).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bons_commande', function (Blueprint $t) {
            $t->id();
            $t->string('numero')->unique();
            $t->foreignId('tiers_id')->constrained('tiers');
            $t->date('date');
            $t->date('livraison_prevue')->nullable();
            $t->string('devise', 3)->default('USD');
            $t->foreignId('projet_id')->nullable()->constrained('projets')->nullOnDelete();
            $t->string('statut')->default('Brouillon')->index();
            $t->text('notes')->nullable();
            $t->decimal('total', 15, 2)->default(0);
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('bon_commande_lignes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('bon_commande_id')->constrained('bons_commande')->cascadeOnDelete();
            $t->foreignId('article_id')->nullable()->constrained('articles')->nullOnDelete();
            $t->string('designation', 250);
            $t->decimal('quantite', 15, 3)->default(1);
            $t->decimal('prix', 15, 4)->default(0);
            $t->decimal('quantite_recue', 15, 3)->default(0);
            $t->timestamps();
        });

        Schema::create('receptions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('bon_commande_id')->constrained('bons_commande')->cascadeOnDelete();
            $t->date('date');
            $t->string('reference')->nullable(); // bon de livraison du fournisseur
            $t->text('notes')->nullable();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('reception_lignes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('reception_id')->constrained('receptions')->cascadeOnDelete();
            $t->foreignId('bon_commande_ligne_id')->constrained('bon_commande_lignes')->cascadeOnDelete();
            $t->decimal('quantite', 15, 3);
            $t->foreignId('mouvement_stock_id')->nullable();
            $t->timestamps();
        });

        Schema::create('factures_fournisseur', function (Blueprint $t) {
            $t->id();
            $t->string('numero_fournisseur');
            $t->foreignId('tiers_id')->constrained('tiers');
            $t->foreignId('bon_commande_id')->nullable()->constrained('bons_commande')->nullOnDelete();
            $t->date('date');
            $t->date('echeance');
            $t->string('devise', 3)->default('USD');
            $t->decimal('montant', 15, 2);
            $t->string('libelle')->nullable();
            $t->foreignId('dette_id')->nullable();
            $t->string('motif_ecart', 500)->nullable();
            $t->boolean('annulee')->default(false);
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['tiers_id', 'numero_fournisseur']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('factures_fournisseur');
        Schema::dropIfExists('reception_lignes');
        Schema::dropIfExists('receptions');
        Schema::dropIfExists('bon_commande_lignes');
        Schema::dropIfExists('bons_commande');
    }
};
