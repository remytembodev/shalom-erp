<?php

namespace App\Http\Controllers;

use App\Models\AppareilPush;
use App\Support\Push;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Abonnement aux notifications push : navigateur (Web Push) sur le web, téléphone (jeton Expo) via l'API mobile.
 */
class PushController extends Controller
{
    /**
     * Services de push des navigateurs acceptés : le serveur n'envoie jamais de requête vers une autre adresse
     * (sinon un abonnement forgé pourrait lui faire appeler n'importe quel site).
     */
    private const SERVICES_WEB = ['fcm.googleapis.com', 'updates.push.services.mozilla.com', 'web.push.apple.com', 'wns2-*.notify.windows.com', '*.notify.windows.com', '*.push.apple.com'];

    /** Abonne ce navigateur. POST /notifications/push/abonner */
    public function abonner(Request $r)
    {
        $d = $r->validate(['endpoint' => 'required|url|max:1000', 'keys.p256dh' => 'required|string|max:200', 'keys.auth' => 'required|string|max:100']);
        $hote = (string) parse_url($d['endpoint'], PHP_URL_HOST);
        $connu = collect(self::SERVICES_WEB)->contains(fn ($motif) => fnmatch($motif, $hote));
        if (! str_starts_with($d['endpoint'], 'https://') || ! $connu) {
            throw ValidationException::withMessages(['endpoint' => 'Service de notification du navigateur non reconnu.']);
        }
        AppareilPush::enregistrer($r->user(), 'web', $d['endpoint'], $d['keys']['p256dh'], $d['keys']['auth'], (string) $r->userAgent());
        // Retenu dans la session : à la déconnexion, ce navigateur cesse de recevoir les notifications du compte
        $r->session()->put('push_endpoint', $d['endpoint']);

        return response()->json(['ok' => true]);
    }

    /** Désabonne ce navigateur. POST /notifications/push/desabonner */
    public function desabonner(Request $r)
    {
        $d = $r->validate(['endpoint' => 'required|string|max:1000']);
        AppareilPush::retirer($r->user(), $d['endpoint']);

        return response()->json(['ok' => true]);
    }

    /** Déconnexion (volontaire ou après inactivité) : ce navigateur ne reçoit plus les notifications du compte. */
    public static function oublierNavigateur(Request $r): void
    {
        if ($r->user() && $r->hasSession() && ($adresse = $r->session()->get('push_endpoint'))) {
            AppareilPush::retirer($r->user(), $adresse);
        }
    }

    /** Notification d'essai vers tous les appareils de l'utilisateur. POST /notifications/push/essai */
    public function essai(Request $r)
    {
        Push::$derniersTickets = [];
        $n = Push::envoyer($r->user(), 'Notification d\'essai', 'Les notifications push fonctionnent sur cet appareil.', '/securite');
        // Depuis le téléphone : on attend la réponse de Google pour dire si la notification arrive vraiment dans la barre
        $probleme = null;
        if ($r->expectsJson() && Push::$derniersTickets) {
            foreach ([3, 3] as $attente) {
                if (! app()->runningUnitTests()) {
                    sleep($attente);
                }
                if ($probleme = Push::verifierRemise(Push::$derniersTickets)) {
                    break;
                }
            }
        }

        return $r->expectsJson() ? response()->json(['appareils' => $probleme ? 0 : $n, 'probleme' => $probleme])
            : back()->with('ok', $n ? "Notification d'essai envoyée à ".pluriel($n, 'appareil(s).') : "Aucun appareil n'a reçu la notification : activez-les d'abord sur ce navigateur ou dans l'application.");
    }

    /** Enregistre le téléphone (jeton Expo). POST /api/notifications/appareil */
    public function appareilMobile(Request $r)
    {
        $d = $r->validate(['jeton' => ['required', 'string', 'max:200', 'regex:/^Expo(nent)?PushToken\[[A-Za-z0-9_\-]+\]$/'], 'appareil' => 'nullable|string|max:120']);
        AppareilPush::enregistrer($r->user(), 'expo', $d['jeton'], null, null, $d['appareil'] ?? null);

        return response()->json(['ok' => true]);
    }

    /** Retire le téléphone (déconnexion). POST /api/notifications/appareil/retirer */
    public function retirerMobile(Request $r)
    {
        $d = $r->validate(['jeton' => 'required|string|max:200']);
        AppareilPush::retirer($r->user(), $d['jeton']);

        return response()->json(['ok' => true]);
    }
}
