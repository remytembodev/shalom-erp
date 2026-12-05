<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Controllers\DemandeController;
use App\Http\Requests\DemandeRequest;
use App\Models\Demande;
use App\Support\Erp;
use App\Support\Notifier;
use Illuminate\Http\Request;

/** Demandes de dépense sur le mobile : liste, création avec justificatif, décision. */
class DemandeApiController extends Controller
{
    private static function demande(Demande $d): array
    {
        return ['id' => $d->id, 'date' => $d->date->toDateString(), 'montant' => $d->montant, 'devise' => $d->devise, 'motif' => $d->motif,
            'statut' => $d->statut, 'projet' => $d->projet?->nom, 'demandeur' => $d->demandeur?->name, 'justificatif' => (bool) $d->justificatif, 'motif_rejet' => $d->motif_rejet,
            'validable' => auth()->user() ? $d->refusValidation(auth()->user()) === null : false,
            'decaissable' => auth()->user() ? $d->refusDecaissement(auth()->user()) === null : false,
            'refus_decaissement' => $d->statut === 'Approuvée' && auth()->user()?->peut('tresorerie', 'w') ? $d->refusDecaissement(auth()->user()) : null];
    }

    /**
     * Demandes de dépense : les siennes, ou toutes pour qui valide ou tient la caisse.
     * GET /api/demandes
     */
    public function demandes(Request $r)
    {
        $u = $r->user();

        return Demande::with(['projet', 'demandeur'])->when(! $u->peut('valider') && ! $u->peut('tresorerie'), fn ($q) => $q->where('demandeur_id', $u->id))
            ->orderByDesc('id')->limit(100)->get()->map(fn ($d) => self::demande($d));
    }

    /**
     * Crée une demande de dépense (justificatif photo possible).
     * POST /api/demandes
     */
    public function creerDemande(DemandeRequest $r)
    {
        return response()->json(self::demande(DemandeController::creer($r->validated(), $r->user(), $r->file('justificatif'))->load(['projet', 'demandeur'])), 201);
    }

    /**
     * Approuve ou rejette une demande.
     * POST /api/demandes/{demande}/decision
     */
    public function deciderDemande(Request $r, Demande $demande)
    {
        abort_if($refus = $demande->refusValidation($r->user()), 422, $refus ?? '');
        $d = $r->validate(['decision' => 'required|in:Approuvée,Rejetée', 'motif_rejet' => 'nullable|string|max:250']);
        $demande->update(['statut' => $d['decision'], 'valideur_id' => $r->user()->id, 'motif_rejet' => $d['decision'] === 'Rejetée' ? ($d['motif_rejet'] ?? null) : null]);
        Erp::journal('Décision sur demande de dépense (mobile)', 'demande', $demande->id, $d['decision']);
        Notifier::demandeDecidee($demande);

        return self::demande($demande->load(['projet', 'demandeur']));
    }
}
