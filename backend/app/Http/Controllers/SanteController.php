<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\DB;

/**
 * Adresse de contrôle pour un service de surveillance (UptimeRobot, Better Stack…) : GET /api/sante.
 * Vérifie la base et l'écriture des fichiers ; ne donne aucun détail technique (statut seulement).
 */
class SanteController extends Controller
{
    /**
     * 200 {"statut":"ok"} si tout fonctionne, 503 {"statut":"erreur"} sinon.
     * GET /api/sante
     */
    public function __invoke()
    {
        try {
            DB::select('select 1');
            $ok = is_writable(storage_path('framework')) && is_writable(storage_path('app/private'));
        } catch (\Throwable) {
            $ok = false;
        }

        return response()->json(['statut' => $ok ? 'ok' : 'erreur'], $ok ? 200 : 503)
            ->header('Cache-Control', 'no-store');
    }
}
