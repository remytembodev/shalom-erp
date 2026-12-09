<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;

/**
 * Réserve l'API interne au personnel : un jeton de l'espace client y est refusé,
 * quelle que soit l'adresse demandée.
 */
class Personnel
{
    public function handle(Request $request, Closure $next)
    {
        abort_unless($request->user() instanceof User, 403, 'Cette page est réservée au personnel.');

        return $next($request);
    }
}
