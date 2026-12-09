<?php

namespace App\Http\Middleware;

use App\Models\CompteClient;
use Closure;
use Illuminate\Http\Request;

/**
 * Espace client (API de l'application mobile) : seul un compte client actif passe.
 * Un compte désactivé perd l'accès aussitôt : son jeton est supprimé.
 */
class EspaceClient
{
    public function handle(Request $request, Closure $next)
    {
        $c = $request->user();
        if (! $c instanceof CompteClient) {
            return response()->json(['message' => 'Cette page est réservée aux clients.'], 403);
        }
        if (! $c->actif) {
            $c->currentAccessToken()?->delete();

            return response()->json(['message' => 'Session expirée.'], 401);
        }

        return $next($request);
    }
}
