<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Models\Equipement;
use App\Models\Intervention;
use App\Models\User;
use App\Support\Maintenance;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/**
 * Interventions (visites préventives et dépannages) : liste, création, planification, déroulé sur site,
 * rapport, photos, signature du client et bon d'intervention. Partagé avec l'API mobile (méthodes statiques).
 */
class InterventionController extends Controller
{
    /** Onglets de la liste. */
    public const VUES = ['a_faire' => 'À faire', 'miennes' => 'Mes interventions', 'terminees' => 'Terminées', 'toutes' => 'Toutes'];

    /**
     * Liste des interventions (à faire par défaut, les plus urgentes et les plus proches d'abord).
     * GET /maintenance
     */
    public function index(Request $r)
    {
        $u = $r->user();
        $vue = array_key_exists($r->query('vue'), self::VUES) ? $r->query('vue') : ($u->peut('maintenance') ? 'a_faire' : 'miennes');
        $q = trim((string) $r->query('q'));
        $interventions = self::requete($u, $vue, $q)->paginate(30)->withQueryString();

        return view('maintenance.index', ['interventions' => $interventions, 'vue' => $vue, 'q' => $q,
            'techniciens' => self::techniciens(), 'compteurs' => [
                'a_faire' => Intervention::visibles($u)->whereIn('statut', Intervention::OUVERTES)->count(),
                'miennes' => Intervention::where('technicien_id', $u->id)->whereIn('statut', Intervention::OUVERTES)->count(),
            ]]);
    }

    /** Requête de la liste, partagée avec l'API. */
    public static function requete(User $u, string $vue, string $q = '')
    {
        $comme = '%'.str_replace(['%', '_'], ['\%', '\_'], $q).'%';

        return Intervention::visibles($u)->with(['tiers', 'technicien', 'equipement', 'contrat'])
            ->when($vue === 'a_faire', fn ($w) => $w->whereIn('statut', Intervention::OUVERTES))
            ->when($vue === 'miennes', fn ($w) => $w->where('technicien_id', $u->id)->whereIn('statut', Intervention::OUVERTES))
            ->when($vue === 'terminees', fn ($w) => $w->whereIn('statut', ['Terminée', 'Annulée']))
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('numero', 'like', $comme)->orWhere('titre', 'like', $comme)
                ->orWhereHas('tiers', fn ($t) => $t->where('nom', 'like', $comme))))
            ->when(in_array($vue, ['terminees', 'toutes'], true), fn ($w) => $w->orderByDesc('id'),
                fn ($w) => $w->orderByRaw("CASE WHEN priorite = 'Urgente' THEN 0 ELSE 1 END")->orderByRaw('date_prevue IS NULL')->orderBy('date_prevue'));
    }

    /** Comptes actifs à qui confier une intervention (techniciens et chefs de projet d'abord). */
    public static function techniciens()
    {
        return User::where('actif', true)->orderByRaw("CASE WHEN role IN ('technicien', 'chef_projet') THEN 0 ELSE 1 END")->orderBy('name')->get(['id', 'name', 'role']);
    }

    /** Règles d'une nouvelle intervention ou de sa planification. */
    public static function regles(): array
    {
        return [
            'tiers_id' => 'required|exists:tiers,id', 'equipement_id' => 'nullable|exists:equipements,id',
            'titre' => 'required|string|max:190', 'description' => 'nullable|string|max:3000',
            'priorite' => ['required', Rule::in(Intervention::PRIORITES)],
            'technicien_id' => ['nullable', Rule::exists('users', 'id')->where('actif', true)], 'date_prevue' => 'nullable|date',
        ];
    }

    /**
     * Enregistre un dépannage signalé par un client.
     * POST /interventions
     */
    public function store(Request $r)
    {
        abort_unless($r->user()->peut('maintenance', 'w'), 403);
        $i = Maintenance::creer($r->validate(self::regles()) + ['type' => 'depannage'], $r->user());

        return redirect("/interventions/{$i->id}")->with('ok', "Intervention {$i->numero} enregistrée".($i->technicien_id ? ' : le technicien est prévenu.' : '.'));
    }

    /**
     * Fiche d'une intervention.
     * GET /interventions/{intervention}
     */
    public function show(Request $r, Intervention $intervention)
    {
        Gate::authorize('view', $intervention);
        $intervention->load(['tiers', 'equipement.interventions', 'contrat', 'technicien', 'auteur', 'photos.user']);

        return view('maintenance.intervention', ['i' => $intervention, 'techniciens' => self::techniciens(), 'facture' => $intervention->facture]);
    }

    /**
     * Planifie, réaffecte ou annule (droit d'écriture sur la maintenance).
     * POST /interventions/{intervention}
     */
    public function update(Request $r, Intervention $intervention)
    {
        Gate::authorize('update', $intervention);
        abort_unless($intervention->ouverte(), 422, 'Cette intervention est close.');
        $d = $r->validate([
            'titre' => 'required|string|max:190', 'description' => 'nullable|string|max:3000', 'priorite' => ['required', Rule::in(Intervention::PRIORITES)],
            'technicien_id' => ['nullable', Rule::exists('users', 'id')->where('actif', true)], 'date_prevue' => 'nullable|date',
            'annuler' => 'nullable|boolean',
        ]);
        $avant = $intervention->technicien_id;
        if ($r->boolean('annuler')) {
            Maintenance::annuler($intervention);

            return back()->with('ok', 'Intervention annulée.');
        }
        unset($d['annuler']);
        if ($intervention->statut === 'Nouvelle' && ! empty($d['technicien_id']) && ! empty($d['date_prevue'])) {
            $d['statut'] = 'Planifiée';
        }
        $intervention->update($d);
        if ($intervention->technicien_id && $intervention->technicien_id !== $avant) {
            Maintenance::prevenirTechnicien($intervention, $r->user());
        }

        return back()->with('ok', 'Intervention mise à jour.');
    }

    /** Arrivée sur site. POST /interventions/{intervention}/demarrer */
    public function demarrer(Request $r, Intervention $intervention)
    {
        Gate::authorize('saisir', $intervention);
        Maintenance::demarrer($intervention);

        return back()->with('ok', 'Intervention démarrée.');
    }

    /** Rapport et fin de l'intervention. POST /interventions/{intervention}/terminer */
    public function terminer(Request $r, Intervention $intervention)
    {
        Gate::authorize('saisir', $intervention);
        $d = $r->validate(['rapport' => 'required|string|max:5000', 'etat_equipement' => ['nullable', Rule::in(Equipement::STATUTS)]],
            ['rapport.required' => 'Décrivez le travail réalisé avant de terminer.']);
        Maintenance::terminer($intervention, $d['rapport'], $d['etat_equipement'] ?? null);

        return back()->with('ok', 'Intervention terminée. Faites signer le bon par le client.');
    }

    /**
     * Signature du client (traits dessinés) ; envoi du bon par e-mail si demandé.
     * POST /interventions/{intervention}/signer
     */
    public function signer(Request $r, Intervention $intervention)
    {
        $envoye = self::enregistrerSignature($r, $intervention);

        return back()->with('ok', 'Bon signé.'.($envoye === true ? ' Il a été envoyé au client par e-mail.' : ($envoye === false ? " Le client n'a pas d'adresse e-mail : téléchargez le bon pour le lui remettre." : '')));
    }

    /** Signature : web et mobile. Renvoie true/false si l'envoi était demandé (envoyé ou non), null sinon. */
    public static function enregistrerSignature(Request $r, Intervention $i): ?bool
    {
        $u = $r->user();
        abort_unless($i->technicien_id === $u->id || $i->modifiablePar($u), 403);
        abort_if($i->signature, 422, 'Ce bon est déjà signé.');
        abort_unless(in_array($i->statut, ['En cours', 'Terminée', 'Planifiée', 'Nouvelle'], true), 422, 'Cette intervention est annulée.');
        $d = $r->validate(['signataire' => 'required|string|max:120', 'traits' => 'required', 'envoyer' => 'nullable|boolean']);
        $traits = is_string($d['traits']) ? json_decode($d['traits'], true) : $d['traits'];
        if ($i->statut !== 'Terminée') {
            // Signature avant la fin : il faut le rapport pour terminer en même temps
            $r->validate(['rapport' => 'required|string|max:5000'], ['rapport.required' => 'Décrivez le travail réalisé avant de faire signer.']);
            Maintenance::terminer($i, $r->input('rapport'), $r->input('etat_equipement'));
        }
        Maintenance::signer($i, $d['signataire'], is_array($traits) ? $traits : []);

        return $r->boolean('envoyer') ? Maintenance::envoyerBon($i->fresh()) : null;
    }

    /** Photo d'intervention. POST /interventions/{intervention}/photos */
    public function photo(Request $r, Intervention $intervention)
    {
        self::ajouterPhoto($r, $intervention);

        return back()->with('ok', 'Photo ajoutée.');
    }

    /** Photo prise sur place, rattachée à l'intervention et au client (technicien assigné ou gestionnaire). Partagée par le web et l'application. */
    public static function ajouterPhoto(Request $r, Intervention $i): Document
    {
        abort_unless($i->technicien_id === $r->user()->id || $i->modifiablePar($r->user()), 403);
        $r->validate(['justificatif' => 'required|file|max:10240|mimes:png,jpg,jpeg,webp,heic', 'legende' => 'nullable|string|max:190'],
            ['justificatif.required' => 'Choisissez une photo.', 'justificatif.mimes' => 'Le fichier doit être une photo.']);
        $f = $r->file('justificatif');

        return Document::create(['intervention_id' => $i->id, 'tiers_id' => $i->tiers_id, 'user_id' => $r->user()->id,
            'nom' => mb_strimwidth(trim((string) $r->input('legende')) ?: 'Photo du '.now()->format('d/m/Y H:i'), 0, 190), 'fichier' => $f->store('documents')]);
    }

    /** Image de la signature du client. GET /interventions/{intervention}/signature */
    public function signature(Request $r, Intervention $intervention)
    {
        abort_unless($intervention->signature && $intervention->visiblePar($r->user()), 404);

        return Storage::response($intervention->signature, null, ['Content-Type' => 'image/png', 'Cache-Control' => 'private, max-age=3600']);
    }

    /** Bon d'intervention PDF. GET /interventions/{intervention}/bon */
    public function bon(Request $r, Intervention $intervention)
    {
        Gate::authorize('view', $intervention);

        return response(Maintenance::bonPdf($intervention), 200, ['Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="bon-intervention-'.$intervention->numero.'.pdf"']);
    }

    /** Envoie (ou renvoie) le bon au client. POST /interventions/{intervention}/envoyer */
    public function envoyer(Request $r, Intervention $intervention)
    {
        abort_unless($intervention->visiblePar($r->user()) && ($intervention->technicien_id === $r->user()->id || $r->user()->peut('maintenance', 'w')), 403);
        abort_unless($intervention->statut === 'Terminée', 422, "Le bon n'est disponible qu'une fois l'intervention terminée.");

        return Maintenance::envoyerBon($intervention)
            ? back()->with('ok', 'Bon envoyé au client.')
            : back()->withErrors(['envoi' => "Envoi impossible : le client n'a pas d'adresse e-mail, ou l'envoi d'e-mails n'est pas configuré."]);
    }
}
