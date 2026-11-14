<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('demandes', function (Blueprint $t) {
            $t->string('justificatif')->nullable(); // photo ou PDF du devis, du reçu…
            $t->string('motif_rejet', 250)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('demandes', fn (Blueprint $t) => $t->dropColumn(['justificatif', 'motif_rejet']));
    }
};
