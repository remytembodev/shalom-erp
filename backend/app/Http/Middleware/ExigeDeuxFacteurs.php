<?php

namespace App\Http\Middleware;

use App\Support\DeuxFacteurs;
use Closure;
use Illuminate\Http\Request;

/** Un profil sensible doit activer la double authentification avant d'accéder au reste de l'ERP. */
class ExigeDeuxFacteurs
{
    /** Redirige vers « Ma sécurité » tant qu'un profil sensible n'a pas activé la 2FA. */
    public function handle(Request $request, Closure $next)
    {
        $u = $request->user();
        if ($u && DeuxFacteurs::obligatoire($u) && ! DeuxFacteurs::actif($u) && ! $request->is('securite', 'securite/*', 'confidentialite', 'confidentialite/*', 'deconnexion')) {
            return redirect('/securite')->with('alerte', 'Votre profil doit activer la double authentification avant de continuer.');
        }

        return $next($request);
    }
}
