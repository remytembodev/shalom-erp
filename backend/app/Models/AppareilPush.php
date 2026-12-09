<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Navigateur (Web Push) ou téléphone (jeton Expo) qui reçoit les notifications push d'un utilisateur ou d'un compte client. */
class AppareilPush extends Model
{
    protected $table = 'appareils_push';

    protected $guarded = [];

    protected $casts = ['dernier_envoi' => 'datetime'];

    protected $hidden = ['jeton', 'cle_p256dh', 'cle_auth'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /** Enregistre (ou rattache au bon compte) un appareil ; un même appareil n'existe qu'une fois. */
    public static function enregistrer(User|CompteClient $u, string $type, string $jeton, ?string $p256dh = null, ?string $auth = null, ?string $appareil = null): self
    {
        $client = $u instanceof CompteClient;

        return self::updateOrCreate(['empreinte' => hash('sha256', $jeton)], [
            'user_id' => $client ? null : $u->id, 'compte_client_id' => $client ? $u->id : null, 'type' => $type, 'jeton' => $jeton, 'cle_p256dh' => $p256dh, 'cle_auth' => $auth,
            'appareil' => $appareil ? mb_substr($appareil, 0, 120) : null,
        ]);
    }

    /** Retire un appareil (déconnexion, désabonnement). */
    public static function retirer(User|CompteClient $u, string $jeton): void
    {
        self::where($u instanceof CompteClient ? 'compte_client_id' : 'user_id', $u->id)->where('empreinte', hash('sha256', $jeton))->delete();
    }

    /** Appareils d'un membre du personnel ou d'un compte client. */
    public static function de(User|CompteClient $u)
    {
        return self::where($u instanceof CompteClient ? 'compte_client_id' : 'user_id', $u->id)->get();
    }
}
