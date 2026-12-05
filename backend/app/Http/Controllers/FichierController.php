<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Models\Intervention;
use App\Models\Operation;
use App\Models\Projet;
use App\Models\Tache;
use App\Models\Tiers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/** Les fichiers ne sont jamais publics : chaque téléchargement vérifie les droits. */
class FichierController extends Controller
{
    /**
     * Télécharge (ou affiche avec ?voir=1) un document de projet, de tâche ou de fiche client, après contrôle de visibilité.
     * GET /api/documents/{document} ; GET /documents/{document}
     */
    public function document(Request $r, Document $document)
    {
        $u = $r->user();
        // Photo d'intervention : visible de qui voit l'intervention (dont le technicien qui l'a prise)
        if ($document->intervention_id) {
            abort_unless(Intervention::find($document->intervention_id)?->visiblePar($u), 403);

            return $r->boolean('voir') ? Storage::response($document->fichier) : Storage::download($document->fichier, $document->nom);
        }
        $ok = $document->tache_id && Tache::find($document->tache_id)?->visiblePar($u)
            ?: ($document->projet_id ? Projet::with('tiers')->find($document->projet_id)?->visiblePar($u) : Tiers::find($document->tiers_id)?->visiblePar($u));
        abort_unless($ok, 403);

        return $r->boolean('voir') ? Storage::response($document->fichier) : Storage::download($document->fichier, $document->nom);
    }

    /**
     * Affiche le justificatif d'une opération de trésorerie.
     * GET /justificatifs/{operation}
     */
    public function justificatif(Operation $operation)
    {
        abort_unless($operation->justificatif, 404);

        return Storage::response($operation->justificatif);
    }
}
