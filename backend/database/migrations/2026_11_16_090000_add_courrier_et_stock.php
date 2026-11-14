<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Registre du courrier entrant et sortant
        Schema::create('courriers', function (Blueprint $t) {
            $t->id();
            $t->string('sens', 10);                       // entrant | sortant
            $t->string('numero', 20)->unique();           // CE-2026-0001 / CS-2026-0001
            $t->date('date');                             // reçu le / envoyé le
            $t->date('date_document')->nullable();        // date portée sur le courrier
            $t->string('reference_externe', 120)->nullable();
            $t->foreignId('tiers_id')->nullable();
            $t->string('correspondant', 190)->nullable(); // expéditeur ou destinataire hors fiche
            $t->string('objet', 255);
            $t->string('type', 40);
            $t->string('mode', 40)->nullable();
            $t->string('priorite', 20)->default('Normale');
            $t->boolean('confidentiel')->default(false);
            $t->string('statut', 20);
            $t->foreignId('affecte_a')->nullable();       // personne chargée du traitement
            $t->text('instruction')->nullable();          // consigne de la direction
            $t->date('echeance')->nullable();             // réponse attendue avant le
            $t->foreignId('projet_id')->nullable();
            $t->foreignId('reponse_a')->nullable();       // courrier entrant auquel ce sortant répond
            $t->string('fichier')->nullable();            // scan ou copie
            $t->string('fichier_nom')->nullable();
            $t->text('notes')->nullable();
            $t->date('traite_le')->nullable();
            $t->foreignId('user_id')->nullable();         // enregistré par
            $t->timestamps();
            $t->index(['sens', 'date']);
            $t->index(['statut', 'affecte_a']);
        });

        // Articles en stock (quantité et coût moyen pondéré tenus à jour à chaque mouvement)
        Schema::create('articles', function (Blueprint $t) {
            $t->id();
            $t->string('reference', 40)->unique();
            $t->string('nom', 190);
            $t->string('categorie', 60);
            $t->string('unite', 20)->default('pièce');
            $t->decimal('quantite', 14, 3)->default(0);
            $t->decimal('cmp', 15, 4)->default(0);        // coût moyen pondéré unitaire, en USD
            $t->decimal('seuil', 14, 3)->default(0);
            $t->string('emplacement', 120)->nullable();
            $t->text('description')->nullable();
            $t->boolean('actif')->default(true);
            $t->timestamps();
        });

        Schema::create('mouvements_stock', function (Blueprint $t) {
            $t->id();
            $t->foreignId('article_id');
            $t->string('type', 15);                       // entree | sortie | retour | inventaire
            $t->decimal('quantite', 14, 3);               // variation signée : + entre, − sort
            $t->decimal('prix_unitaire', 15, 4);          // USD
            $t->decimal('valeur', 15, 2);                 // USD, signée
            $t->decimal('stock_apres', 14, 3);
            $t->date('date');
            $t->foreignId('projet_id')->nullable();
            $t->foreignId('tiers_id')->nullable();        // fournisseur
            $t->string('reference', 120)->nullable();     // bon de livraison, bon de sortie…
            $t->string('motif', 255)->nullable();
            $t->foreignId('user_id')->nullable();
            $t->timestamps();
            $t->index(['article_id', 'date']);
            $t->index('projet_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mouvements_stock');
        Schema::dropIfExists('articles');
        Schema::dropIfExists('courriers');
    }
};
