<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Période couverte par la facture d'un contrat de maintenance : on sait ce qui est déjà facturé, sans trou ni doublon. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('factures', function (Blueprint $t) {
            $t->date('periode_debut')->nullable()->after('contrat_id');
            $t->date('periode_fin')->nullable()->after('periode_debut');
        });
    }

    public function down(): void
    {
        Schema::table('factures', function (Blueprint $t) {
            $t->dropColumn(['periode_debut', 'periode_fin']);
        });
    }
};
