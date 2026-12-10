<?php

namespace App\Support;

use App\Models\Reunion;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Lien avec le serveur de conférence LiveKit (salle de réunion audio + partage d'écran).
 *
 * L'ERP ne transporte ni le son ni les écrans : il délivre à chaque participant autorisé un laissez-passer
 * signé (jeton JWT, durée limitée) pour une seule salle, sans caméra, et pilote la salle (terminer, couper
 * un micro, retirer quelqu'un) par l'API serveur de LiveKit. Le secret ne quitte jamais le serveur.
 */
class Visio
{
    /** Validité d'un laissez-passer : le temps d'entrer dans la salle (la connexion reste ouverte ensuite). */
    public const VALIDITE = 6 * 3600;

    /** Vrai quand l'adresse et les deux clés LiveKit sont renseignées dans .env (sinon la salle de réunion reste fermée). */
    public static function configuree(): bool
    {
        return filled(config('services.livekit.url')) && filled(config('services.livekit.key')) && filled(config('services.livekit.secret'));
    }

    /** Adresse wss:// du serveur de conférence, pour l'application et le navigateur. */
    public static function url(): string
    {
        return (string) config('services.livekit.url');
    }

    /** Identité du participant dans la salle : stable, sans donnée personnelle. */
    public static function identite(User $u): string
    {
        return 'u'.$u->id;
    }

    /** Retrouve l'utilisateur derrière une identité de la salle (« u12 » → 12). */
    public static function utilisateurDe(string $identite): ?int
    {
        return preg_match('/^u(\d+)$/', $identite, $m) ? (int) $m[1] : null;
    }

    /**
     * Laissez-passer pour entrer dans la salle de la réunion. Sources permises : micro et écran partagé
     * (jamais la caméra : réunion audio). L'organisateur reçoit en plus les droits d'administration de la salle.
     */
    public static function jeton(Reunion $r, User $u): string
    {
        $organisateur = $r->geree($u);

        return self::signer([
            'sub' => self::identite($u),
            'name' => $u->name,
            'metadata' => json_encode(['role' => $u->libelleRole(), 'organisateur' => $r->organisateur_id === $u->id], JSON_UNESCAPED_UNICODE),
            'video' => [
                'room' => $r->salle, 'roomJoin' => true,
                'canPublish' => true, 'canSubscribe' => true, 'canPublishData' => true, 'canUpdateOwnMetadata' => true,
                'canPublishSources' => ['microphone', 'screen_share', 'screen_share_audio'],
                'roomAdmin' => $organisateur,
            ],
        ], self::VALIDITE);
    }

    /** Ferme la salle pour tout le monde (fin de réunion). Sans conséquence si la salle n'existe pas encore. */
    public static function fermer(Reunion $r): bool
    {
        return self::appeler('DeleteRoom', ['room' => $r->salle], $r);
    }

    /** Coupe le micro d'un participant (il pourra le rallumer : c'est une demande de silence, pas une exclusion). */
    public static function couperMicro(Reunion $r, string $identite, string $piste): bool
    {
        return self::appeler('MutePublishedTrack', ['room' => $r->salle, 'identity' => $identite, 'track_sid' => $piste, 'muted' => true], $r);
    }

    /** Fait sortir un participant de la salle. */
    public static function retirer(Reunion $r, string $identite): bool
    {
        return self::appeler('RemoveParticipant', ['room' => $r->salle, 'identity' => $identite], $r);
    }

    /** Appel à l'API serveur de LiveKit (Twirp) avec un jeton d'administration de la seule salle concernée. */
    private static function appeler(string $methode, array $corps, Reunion $r): bool
    {
        if (! self::configuree()) {
            return false;
        }
        $base = preg_replace('#^ws(s?)://#', 'http$1://', rtrim(self::url(), '/'));
        $jeton = self::signer(['video' => ['room' => $r->salle, 'roomAdmin' => true, 'roomCreate' => true]], 120);
        try {
            $reponse = Http::withToken($jeton)->acceptJson()->timeout(10)->post("{$base}/twirp/livekit.RoomService/{$methode}", $corps);
            // Salle déjà fermée ou participant déjà parti : le but est atteint
            if ($reponse->successful() || $reponse->status() === 404) {
                return true;
            }
            Log::warning("Salle de réunion {$r->id} : {$methode} refusé ({$reponse->status()}) ".mb_substr($reponse->body(), 0, 200));
        } catch (\Throwable $e) {
            Log::warning("Salle de réunion {$r->id} : {$methode} impossible : ".$e->getMessage());
        }

        return false;
    }

    /** Jeton JWT signé HS256 avec le secret du projet LiveKit. */
    private static function signer(array $contenu, int $duree): string
    {
        $b64 = fn (string $s) => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
        $entete = $b64(json_encode(['alg' => 'HS256', 'typ' => 'JWT']));
        $charge = $b64(json_encode(['iss' => (string) config('services.livekit.key'), 'nbf' => time() - 10, 'exp' => time() + $duree] + $contenu, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $signature = $b64(hash_hmac('sha256', "{$entete}.{$charge}", (string) config('services.livekit.secret'), true));

        return "{$entete}.{$charge}.{$signature}";
    }
}
