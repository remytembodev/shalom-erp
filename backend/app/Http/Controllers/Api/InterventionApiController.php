<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Controllers\InterventionController;
use App\Models\Equipement;
use App\Models\Intervention;
use App\Support\Maintenance;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Interventions sur l'application mobile : le technicien voit les siennes, les démarre, rédige le rapport,
 * ajoute des photos et fait signer le client sur l'écran. Mêmes règles que le web (InterventionController).
 */
class InterventionApiController extends Controller
{
    /** Liste (à faire par défaut). GET /api/interventions */
    public function index(Request $r)
    {
        $u = $r->user();
        $vue = in_array($r->query('vue'), ['a_faire', 'miennes', 'terminees'], true) ? $r->query('vue') : ($u->peut('maintenance') ? 'a_faire' : 'miennes');

        return InterventionController::requete($u, $vue)->limit(100)->get()->map(fn ($i) => self::resume($i))->values();
    }

    private static function resume(Intervention $i): array
    {
        return ['id' => $i->id, 'numero' => $i->numero, 'type' => $i->libelleType(), 'titre' => $i->titre, 'client' => $i->tiers->nom,
            'statut' => $i->statut, 'priorite' => $i->priorite, 'date_prevue' => $i->date_prevue?->format('Y-m-d H:i'), 'retard' => $i->enRetard(), 'delai_depasse' => $i->ouverte() && $i->delaiDepasse(),
            'technicien' => $i->technicien?->name, 'equipement' => $i->equipement?->libelle(), 'signee' => (bool) $i->signee_le];
    }

    /** Fiche. GET /api/interventions/{intervention} */
    public function show(Request $r, Intervention $intervention)
    {
        $u = $r->user();
        Gate::forUser($u)->authorize('view', $intervention);
        $i = $intervention->load(['tiers', 'equipement', 'contrat', 'technicien', 'photos']);

        return self::resume($i) + [
            'description' => $i->description, 'rapport' => $i->rapport, 'couverte' => $i->couverte,
            'contrat' => $i->contrat?->reference, 'debut_le' => $i->debut_le?->format('Y-m-d H:i'), 'terminee_le' => $i->terminee_le?->format('Y-m-d H:i'),
            'client_detail' => ['telephone' => $i->tiers->telephone, 'adresse' => $i->tiers->adresse, 'email' => $i->tiers->email, 'contact' => $i->tiers->contact],
            'equipement_detail' => $i->equipement ? ['numero_serie' => $i->equipement->numero_serie, 'garantie' => $i->equipement->fin_garantie?->toDateString(), 'statut' => $i->equipement->statut] : null,
            'signataire' => $i->signataire, 'signee_le' => $i->signee_le?->format('Y-m-d H:i'),
            'photos' => $i->photos->map(fn ($p) => ['id' => $p->id, 'nom' => $p->nom, 'image' => "/documents/{$p->id}?voir=1"])->values(),
            'etats_equipement' => Equipement::STATUTS,
            // Ce que l'utilisateur peut faire sur cette fiche
            'saisissable' => $i->saisissablePar($u), 'signable' => ! $i->signature && in_array($i->statut, ['En cours', 'Terminée'], true) && ($i->technicien_id === $u->id || $i->modifiablePar($u)),
        ];
    }

    /** POST /api/interventions/{intervention}/demarrer */
    public function demarrer(Request $r, Intervention $intervention)
    {
        Gate::authorize('saisir', $intervention);
        Maintenance::demarrer($intervention);

        return ['ok' => true, 'statut' => $intervention->statut];
    }

    /** POST /api/interventions/{intervention}/terminer */
    public function terminer(Request $r, Intervention $intervention)
    {
        Gate::authorize('saisir', $intervention);
        $d = $r->validate(['rapport' => 'required|string|max:5000', 'etat_equipement' => ['nullable', Rule::in(Equipement::STATUTS)]],
            ['rapport.required' => 'Décrivez le travail réalisé avant de terminer.']);
        Maintenance::terminer($intervention, $d['rapport'], $d['etat_equipement'] ?? null);

        return ['ok' => true, 'statut' => 'Terminée'];
    }

    /** Signature du client (et fin de l'intervention si besoin). POST /api/interventions/{intervention}/signature */
    public function signature(Request $r, Intervention $intervention)
    {
        $envoye = InterventionController::enregistrerSignature($r, $intervention);

        return ['ok' => true, 'envoye' => $envoye];
    }

    /** POST /api/interventions/{intervention}/photos */
    public function photo(Request $r, Intervention $intervention)
    {
        $p = InterventionController::ajouterPhoto($r, $intervention);

        return response()->json(['ok' => true, 'id' => $p->id], 201);
    }
}
