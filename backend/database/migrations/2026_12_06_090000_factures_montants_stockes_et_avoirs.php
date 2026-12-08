<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Factures : montant encaissé et montant des avoirs stockés (mis à jour à chaque paiement ou avoir),
 * pour lister, filtrer et totaliser en SQL au lieu de recalculer chaque facture une par une.
 * Avoirs (notes de crédit) numérotés qui réduisent une facture. Motif d'annulation d'une facture.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('factures', function (Blueprint $t) {
            $t->decimal('montant_paye', 15, 2)->default(0)->after('total');
            $t->decimal('montant_avoirs', 15, 2)->default(0)->after('montant_paye');
            $t->string('motif_annulation', 250)->nullable()->after('annulee');
            $t->index(['annulee', 'echeance']);
            $t->index('date');
        });

        Schema::create('avoirs', function (Blueprint $t) {
            $t->id();
            $t->string('numero', 20)->unique();             // AV-2026-0001
            $t->foreignId('facture_id')->constrained('factures');
            $t->date('date');
            $t->decimal('montant', 15, 2);                  // dans la devise de la facture, TTC
            $t->string('motif', 250);
            $t->boolean('annule')->default(false);
            $t->string('motif_annulation', 250)->nullable();
            $t->foreignId('user_id')->nullable()->constrained('users');
            $t->timestamps();
        });

        // Reprise de l'existant : ce qui a déjà été encaissé sur chaque facture
        DB::statement('UPDATE factures SET montant_paye = COALESCE((SELECT SUM(o.montant_facture) FROM operations o
            WHERE o.facture_id = factures.id AND o.annulee = ? AND o.annule_de IS NULL), 0)', [false]);
    }

    public function down(): void
    {
        Schema::dropIfExists('avoirs');
        Schema::table('factures', function (Blueprint $t) {
            $t->dropIndex(['annulee', 'echeance']);
            $t->dropIndex(['date']);
            $t->dropColumn(['montant_paye', 'montant_avoirs', 'motif_annulation']);
        });
    }
};
