<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Retours en arrière réservés à l'administrateur : rien n'est définitif pour lui.
 * Mouvements de stock et clôtures annulables, phases et modèles restaurables,
 * lien conservé entre une demande et son paiement annulé, journal avec l'ancienne et la nouvelle valeur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('demandes', function (Blueprint $t) {
            $t->unsignedBigInteger('operation_annulee_id')->nullable(); // paiement annulé, pour le rétablir
        });
        Schema::table('mouvements_stock', function (Blueprint $t) {
            $t->boolean('annule')->default(false);
            $t->unsignedBigInteger('annule_de')->nullable(); // mouvement inverse : n° du mouvement annulé
        });
        Schema::table('clotures', function (Blueprint $t) {
            $t->boolean('annulee')->default(false);
            $t->string('motif_annulation', 250)->nullable();
        });
        Schema::table('phases', function (Blueprint $t) {
            $t->softDeletes();
            $t->json('taches_detachees')->nullable(); // tâches de la phase au moment de sa suppression
        });
        Schema::table('modeles', function (Blueprint $t) {
            $t->softDeletes();
        });
        Schema::table('journal', function (Blueprint $t) {
            $t->text('detail')->nullable()->change(); // ancienne → nouvelle valeur
        });
    }

    public function down(): void
    {
        Schema::table('demandes', fn (Blueprint $t) => $t->dropColumn('operation_annulee_id'));
        Schema::table('mouvements_stock', fn (Blueprint $t) => $t->dropColumn(['annule', 'annule_de']));
        Schema::table('clotures', fn (Blueprint $t) => $t->dropColumn(['annulee', 'motif_annulation']));
        Schema::table('phases', fn (Blueprint $t) => $t->dropColumn(['deleted_at', 'taches_detachees']));
        Schema::table('modeles', fn (Blueprint $t) => $t->dropColumn('deleted_at'));
    }
};
