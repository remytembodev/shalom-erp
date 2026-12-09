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
        $h->set('Permissions-Policy', 'geolocation=(), microphone=(self), payment=(), usb=()');
        $h->set('Cross-Origin-Opener-Policy', 'same-origin');
        if (! $h->has('Content-Security-Policy') && str_contains((string) $h->get('Content-Type'), 'text/html')) {
            $h->set('Content-Security-Policy', "default-src 'self'; img-src 'self' data: blob:; style-src 'self' 'unsafe-inline'; script-src 'self' 'nonce-".app('csp-nonce')."'; "
                ."font-src 'self'; connect-src 'self'; frame-ancestors 'none'; base-uri 'self'; form-action 'self'; object-src 'none'");
        }
        if ($request->isSecure()) {
            $h->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $reponse;
    }
}
