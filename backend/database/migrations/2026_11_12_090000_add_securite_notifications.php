<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->text('deux_facteurs_secret')->nullable();          // chiffré
            $t->text('deux_facteurs_secours')->nullable();         // codes de secours hachés, chiffrés
            $t->dateTime('deux_facteurs_actif_le')->nullable();
            $t->unsignedBigInteger('deux_facteurs_dernier_pas')->nullable(); // empêche de rejouer un code
            $t->boolean('notifications_email')->default(true);
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['deux_facteurs_secret', 'deux_facteurs_secours', 'deux_facteurs_actif_le', 'deux_facteurs_dernier_pas', 'notifications_email']));
    }
};
