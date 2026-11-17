<?php

namespace App\Http\Middleware;

use App\Support\Confidentialite;
use Closure;
use Illuminate\Http\Request;

/**
 * Tant que la version en vigueur de la politique de confidentialité n'est pas acceptée, l'utilisateur ne peut rien faire
 * d'autre que la lire, l'accepter ou se déconnecter. Web : redirection ; API mobile : réponse 403 avec un code dédié.
 */
class ExigeConfidentialite
{
    private const LIBRES = ['confidentialite', 'confidentialite/*', 'deconnexion', 'api/confidentialite', 'api/confidentialite/*', 'api/moi', 'api/deconnexion'];

    public function handle(Request $request, Closure $next)
    {
        $u = $request->user();
        if ($u && ! Confidentialite::acceptee($u) && ! $request->is(...self::LIBRES)) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json(['message' => 'Acceptez la politique de confidentialité pour continuer.', 'code' => 'confidentialite_requise'], 403);
            }

            return redirect('/confidentialite/accepter');
        }

        return $next($request);
    }
}
