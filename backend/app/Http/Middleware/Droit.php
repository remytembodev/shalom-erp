<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/** Contrôle d'accès par profil : droit:module ou droit:module,w */
class Droit
{
    /** Utilisation dans les routes : droit:module (lecture) ou droit:module,w (écriture). */
    public function handle(Request $request, Closure $next, string $module, string $niveau = 'r')
    {
        $u = $request->user();
        abort_unless($u && $u->actif && $u->peut($module, $niveau), 403, "Votre profil n'autorise pas cette action.");

        return $next($request);
    }
}
