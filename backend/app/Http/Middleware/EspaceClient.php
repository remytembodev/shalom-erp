<?php

namespace App\Http\Middleware;

use App\Models\CompteClient;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Espace client : seul un compte client actif passe. Un compte désactivé perd l'accès aussitôt
 * (session fermée sur le web, jeton supprimé sur le téléphone).
 */
class EspaceClient
{
    public function handle(Request $request, Closure $next)
    {
        $api = $request->is('api/*');
        $c = $api ? $request->user() : Auth::guard('client')->user();
        if (! $c instanceof CompteClient) {
            return $api ? response()->json(['message' => 'Cette page est réservée aux clients.'], 403) : redirect('/espace-client/connexion');
        }
        if (! $c->actif) {
            if ($api) {
                $c->currentAccessToken()?->delete();

                return response()->json(['message' => 'Session expirée.'], 401);
            }
            Auth::guard('client')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect('/espace-client/connexion');
        }
        // Le reste du code de l'espace client lit le compte avec $request->user()
        $request->setUserResolver(fn () => $c);

        return $next($request);
    }
}
