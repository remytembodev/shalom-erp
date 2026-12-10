<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** En-têtes de protection du navigateur sur toutes les réponses ; le serveur n'annonce ni sa technologie ni sa version. */
class EnTetesSecurite
{
    /** Ajoute les en-têtes de sécurité à chaque réponse. */
    public function handle(Request $request, Closure $next): Response
    {
        $reponse = $next($request);
        if (function_exists('header_remove')) {
            header_remove('X-Powered-By');
        }
        $h = $reponse->headers;
        $h->remove('X-Powered-By');
        $h->set('X-Content-Type-Options', 'nosniff');
        $h->set('X-Frame-Options', 'DENY');
        $h->set('Referrer-Policy', 'same-origin');
        // Micro et partage d'écran autorisés pour le site lui-même (salle de réunion, messages vocaux)
        $h->set('Permissions-Policy', 'geolocation=(), microphone=(self), display-capture=(self), payment=(), usb=()');
        $h->set('Cross-Origin-Opener-Policy', 'same-origin');
        if (! $h->has('Content-Security-Policy') && str_contains((string) $h->get('Content-Type'), 'text/html')) {
            $h->set('Content-Security-Policy', "default-src 'self'; img-src 'self' data: blob:; style-src 'self' 'unsafe-inline'; script-src 'self' 'nonce-".app('csp-nonce')."'; "
                ."font-src 'self'; connect-src 'self'".self::serveurConference()."; media-src 'self' blob:; frame-ancestors 'none'; base-uri 'self'; form-action 'self'; object-src 'none'");
        }
        if ($request->isSecure()) {
            $h->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $reponse;
    }

    /** Serveur de conférence (salle de réunion) : connexion temps réel wss:// et son adresse https:// (vérifications de LiveKit). */
    private static function serveurConference(): string
    {
        $hote = parse_url((string) config('services.livekit.url'), PHP_URL_HOST);
        if (! $hote || ! preg_match('/^[a-z0-9.-]+$/i', $hote)) {
            return '';
        }
        $port = parse_url((string) config('services.livekit.url'), PHP_URL_PORT);
        $origine = $hote.($port ? ':'.$port : '');
        $local = in_array($hote, ['localhost', '127.0.0.1'], true);

        return " wss://{$origine} https://{$origine}".($local ? " ws://{$origine} http://{$origine}" : '');
    }
}
