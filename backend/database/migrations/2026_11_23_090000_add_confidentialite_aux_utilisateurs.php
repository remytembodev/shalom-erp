<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Acceptation de la politique de confidentialité : version acceptée et date. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->string('confidentialite_version', 20)->nullable();
            $t->dateTime('confidentialite_acceptee_le')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['confidentialite_version', 'confidentialite_acceptee_le']));
    }
};
