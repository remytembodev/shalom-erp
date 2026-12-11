<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Courrier envoyé : date réelle d'envoi et accusé de réception.
 * - envoye_le : jour où le courrier est parti (distinct de la date d'enregistrement d'un courrier « À envoyer ») ;
 * - accuse_requis : un accusé de réception est attendu (toujours vrai pour un courrier enregistré « À envoyer ») ;
 * - accuse_le, accuse_par, accuse_fichier : réception confirmée par le destinataire (date, nom de la personne, décharge signée).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('courriers', function (Blueprint $t) {
            $t->date('envoye_le')->nullable()->after('date');
            $t->boolean('accuse_requis')->default(false)->after('traite_le');
            $t->date('accuse_le')->nullable()->after('accuse_requis');
            $t->string('accuse_par', 120)->nullable()->after('accuse_le');
            $t->string('accuse_fichier')->nullable()->after('accuse_par');
            $t->string('accuse_fichier_nom')->nullable()->after('accuse_fichier');
        });

        // Courriers déjà partis : la date enregistrée était la date d'envoi
        DB::table('courriers')->where('sens', 'sortant')->whereIn('statut', ['Envoyé', 'Classé'])->update(['envoye_le' => DB::raw('date')]);
    }

    public function down(): void
    {
        Schema::table('courriers', function (Blueprint $t) {
            $t->dropColumn(['envoye_le', 'accuse_requis', 'accuse_le', 'accuse_par', 'accuse_fichier', 'accuse_fichier_nom']);
        });
    }
};
