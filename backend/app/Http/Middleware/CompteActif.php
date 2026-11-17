<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Un compte désactivé perd l'accès immédiatement, sur le web comme sur le mobile,
 * même si une session ou un jeton avait survécu à la désactivation.
 */
class CompteActif
{
    /** Déconnecte un compte désactivé (web) ou supprime son jeton (API). */
    public function handle(Request $request, Closure $next)
    {
        $u = $request->user();
        if ($u && ! $u->actif) {
            if ($request->expectsJson() || $request->is('api/*')) {
                $u->currentAccessToken()?->delete();

                return response()->json(['message' => 'Session expirée.'], 401);
            }
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect('/connexion');
        }

        return $next($request);
    }
}
