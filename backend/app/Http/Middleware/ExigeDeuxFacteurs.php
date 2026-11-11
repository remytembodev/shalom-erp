<?php

namespace App\Http\Middleware;

use App\Support\DeuxFacteurs;
use Closure;
use Illuminate\Http\Request;

/** Un profil sensible doit activer la double authentification avant d'accéder au reste de l'ERP. */
class ExigeDeuxFacteurs
{
    public function handle(Request $request, Closure $next)
    {
        $u = $request->user();
        if ($u && DeuxFacteurs::obligatoire($u) && ! DeuxFacteurs::actif($u) && ! $request->is('securite', 'securite/*', 'deconnexion')) {
            return redirect('/securite')->with('alerte', 'Votre profil doit activer la double authentification avant de continuer.');
        }

        return $next($request);
    }
}
