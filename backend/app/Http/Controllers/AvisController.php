<?php

namespace App\Http\Controllers;

use App\Models\Avis;
use App\Support\Notifications;
use Illuminate\Http\Request;

/** Historique « Pour vous » : un avis ouvert est marqué comme lu et disparaît de la cloche. */
class AvisController extends Controller
{
    /** GET /avis/{avis} : marque comme lu puis ouvre la page concernée. */
    public function ouvrir(Request $r, Avis $avis)
    {
        abort_unless($avis->user_id === $r->user()->id, 404);
        $avis->lu_le ??= now();
        $avis->save();

        return redirect($avis->lien && str_starts_with($avis->lien, '/') && ! str_starts_with($avis->lien, '//') ? $avis->lien : '/');
    }

    /** POST /avis/tout-lu (site) et /api/avis/tout-lu (application) : vide la rubrique « Pour vous ». */
    public function toutLu(Request $r)
    {
        Avis::where('user_id', $r->user()->id)->whereNull('lu_le')->update(['lu_le' => now()]);

        return $r->expectsJson() ? ['ok' => true] : back();
    }

    /** POST /api/avis/{avis}/lu : l'application ouvre la page elle-même, elle signale seulement la lecture. */
    public function lu(Request $r, Avis $avis)
    {
        abort_unless($avis->user_id === $r->user()->id, 404);
        $avis->update(['lu_le' => $avis->lu_le ?? now()]);

        return ['ok' => true];
    }

    /** POST /notifications/vues (site) : la cloche a été ouverte, son compteur revient à 0. */
    public function vues(Request $r)
    {
        Notifications::marquerVues($r->user());

        return $r->expectsJson() ? ['ok' => true] : back();
    }
}
