<?php

namespace App\Http\Middleware;

use App\Http\Controllers\PushController;
use App\Support\Erp;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Déconnexion automatique après une période d'inactivité (paramètre « inactivite_minutes », 30 min par défaut).
 * L'heure de la dernière action est gardée en session ; le navigateur prévient l'utilisateur une minute avant
 * et signale l'activité locale (saisie d'un long formulaire) par GET /activite.
 */
class DeconnexionInactivite
{
    public function handle(Request $request, Closure $next)
    {
        if (! Auth::guard('web')->check() || ! $request->hasSession()) {
            return $next($request);
        }
        $limite = self::minutes() * 60;
        $derniere = $request->session()->get('derniere_activite');
        if ($derniere && now()->getTimestamp() - $derniere > $limite) {
            PushController::oublierNavigateur($request);
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            $message = 'Vous avez été déconnecté après '.self::minutes().' minutes d’inactivité. Reconnectez-vous pour continuer.';
            if ($request->expectsJson()) {
                return response()->json(['message' => $message], 401);
            }

            return redirect('/connexion')->withErrors(['email' => $message]);
        }
        $request->session()->put('derniere_activite', now()->getTimestamp());

        return $next($request);
    }

    /** Durée d'inactivité autorisée, en minutes (5 à 480). */
    public static function minutes(): int
    {
        return max(5, min(480, (int) Erp::param('inactivite_minutes')));
    }
}
