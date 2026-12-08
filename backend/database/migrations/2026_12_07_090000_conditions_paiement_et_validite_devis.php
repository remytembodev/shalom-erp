<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Conditions de paiement propres à un client (acompte à la commande, délai de paiement des factures),
 * à défaut celles des paramètres de l'entreprise. Date de validité des devis.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tiers', function (Blueprint $t) {
            $t->decimal('acompte_pct', 5, 2)->nullable();          // % facturé à la commande ; vide = paramètre de l'entreprise
            $t->unsignedSmallInteger('delai_paiement_jours')->nullable(); // vide = paramètre de l'entreprise
        });
        Schema::table('devis', function (Blueprint $t) {
            $t->date('valide_jusqu')->nullable()->after('date');
        });

        // Reprise : les devis existants gardent la validité de 30 jours qui figurait sur le PDF
        foreach (DB::table('devis')->whereNull('valide_jusqu')->get(['id', 'date']) as $d) {
            DB::table('devis')->where('id', $d->id)->update(['valide_jusqu' => date('Y-m-d', strtotime(substr((string) $d->date, 0, 10).' +30 days'))]);
        }
    }

    public function down(): void
    {
        Schema::table('devis', fn (Blueprint $t) => $t->dropColumn('valide_jusqu'));
        Schema::table('tiers', fn (Blueprint $t) => $t->dropColumn(['acompte_pct', 'delai_paiement_jours']));
    }
};
