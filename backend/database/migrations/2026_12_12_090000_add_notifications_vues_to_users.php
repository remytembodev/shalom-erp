<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Notifications déjà vues par chaque utilisateur (empreintes courtes) : le compteur de la cloche, sur le web
 * et sur le téléphone, ne compte que les nouvelles et revient à 0 dès que la liste a été ouverte.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->json('notifications_vues')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->dropColumn('notifications_vues');
        });
    }
};
