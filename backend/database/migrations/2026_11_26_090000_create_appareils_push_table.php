<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Notifications push : navigateurs abonnés (Web Push) et téléphones (jeton Expo) de chaque utilisateur,
 * et la préférence « recevoir les notifications push ».
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('appareils_push', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->string('type', 10);               // web | expo
            $t->text('jeton');                    // adresse d'abonnement du navigateur, ou jeton Expo du téléphone
            $t->char('empreinte', 64)->unique();  // sha256 du jeton : un appareil n'est enregistré qu'une fois
            $t->string('cle_p256dh', 200)->nullable(); // clés de chiffrement du navigateur (Web Push)
            $t->string('cle_auth', 100)->nullable();
            $t->string('appareil', 120)->nullable();
            $t->timestamp('dernier_envoi')->nullable();
            $t->timestamps();
            $t->index(['user_id', 'type']);
        });
        Schema::table('users', function (Blueprint $t) {
            $t->boolean('notifications_push')->default(true);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('appareils_push');
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('notifications_push'));
    }
};
