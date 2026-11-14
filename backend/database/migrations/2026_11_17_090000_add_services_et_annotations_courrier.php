<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Services internes de l'entreprise (organigramme) — distincts du catalogue « services » vendus aux clients
        Schema::create('departements', function (Blueprint $t) {
            $t->id();
            $t->string('nom', 120)->unique();
            $t->foreignId('responsable_id')->nullable(); // chef de service
            $t->boolean('actif')->default(true);
            $t->timestamps();
        });

        Schema::table('users', function (Blueprint $t) {
            $t->foreignId('departement_id')->nullable()->after('role');
        });

        Schema::table('courriers', function (Blueprint $t) {
            $t->foreignId('departement_id')->nullable()->after('affecte_a');
            $t->index('departement_id');
        });

        // Circuit du courrier : annotations de la hiérarchie, transmissions entre services, changements d'état
        Schema::create('courrier_annotations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('courrier_id');
            $t->foreignId('user_id')->nullable();
            $t->string('type', 20);                   // annotation | imputation | transfert | statut
            $t->string('mentions', 255)->nullable();  // « Pour attribution · Urgent »
            $t->text('texte')->nullable();
            $t->foreignId('departement_id')->nullable();
            $t->foreignId('affecte_a')->nullable();
            $t->string('statut', 20)->nullable();
            $t->timestamps();
            $t->index('courrier_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('courrier_annotations');
        Schema::table('courriers', function (Blueprint $t) {
            $t->dropIndex(['departement_id']);
            $t->dropColumn('departement_id');
        });
        Schema::table('users', function (Blueprint $t) {
            $t->dropColumn('departement_id');
        });
        Schema::dropIfExists('departements');
    }
};
