<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Controllers\CourrierController;
use App\Models\Courrier;
use App\Models\CourrierAnnotation;
use App\Models\Departement;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/** Courrier dans l'application mobile : mêmes règles que le web (CourrierController). */
class CourrierApiController extends Controller
{
    /** Format JSON court d'un courrier pour les listes du mobile. */
    private static function resume(Courrier $c): array
    {
        return [
            'id' => $c->id, 'numero' => $c->numero, 'sens' => $c->sens, 'date' => $c->date->toDateString(), 'objet' => $c->objet,
            'correspondant' => $c->nomCorrespondant(), 'type' => $c->type, 'priorite' => $c->priorite, 'statut' => $c->statut,
            'confidentiel' => $c->confidentiel, 'echeance' => $c->echeance?->toDateString(), 'retard' => $c->enRetard(), 'en_attente' => $c->enAttente(),
            'responsable' => $c->responsable?->name, 'service' => $c->departement?->nom, 'copie' => (bool) $c->fichier,
            'nb_reponses' => $c->reponses_count ?? $c->reponses()->count(),
            'envoye_le' => $c->envoye_le?->toDateString(), 'accuse_attendu' => $c->accuseAttendu(), 'accuse_le' => $c->accuse_le?->toDateString(),
        ];
    }

    /**
     * Courriers pour le mobile : confiés à moi, mon service, en attente, tout (selon les droits).
     * GET /api/courriers
     */
    public function index(Request $r)
    {
        $u = $r->user();
        $vue = $r->query('vue', 'mes');
        $services = Departement::where('responsable_id', $u->id)->pluck('id')->push($u->departement_id)->filter()->unique()->values()->all();
        $q = Courrier::visibles($u)->with(['tiers', 'responsable', 'departement'])->withCount('reponses')
            ->when($vue === 'mes', fn ($q) => $q->where('affecte_a', $u->id)->whereIn('statut', ['À traiter', 'En cours', 'À envoyer']))
            ->when($vue === 'service', fn ($q) => $q->whereIn('departement_id', $services ?: [0]))
            ->when($vue === 'accuses', fn ($q) => $q->accusesAttendus())
            ->when($vue === 'attente', fn ($q) => $q->where(fn ($w) => $w->where(fn ($e) => $e->where('sens', 'entrant')->whereIn('statut', ['À traiter', 'En cours']))
                ->orWhere(fn ($s) => $s->where('sens', 'sortant')->where('statut', 'À envoyer'))))
            ->when($r->filled('q'), function ($q) use ($r) {
                $c = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], trim($r->q)).'%';
                $q->where(fn ($w) => $w->where('objet', 'like', $c)->orWhere('numero', 'like', $c)->orWhere('correspondant', 'like', $c)
                    ->orWhereHas('tiers', fn ($t) => $t->where('nom', 'like', $c)));
            })
            ->orderByDesc('date')->orderByDesc('id')->limit(100);

        return [
            'courriers' => $q->get()->map(fn ($c) => self::resume($c))->values(),
            'vues' => array_values(array_filter([
                ['cle' => 'mes', 'libelle' => 'Confiés à moi'],
                $services ? ['cle' => 'service', 'libelle' => 'Mon service'] : null,
                ['cle' => 'attente', 'libelle' => 'En attente'],
                Courrier::visibles($u)->accusesAttendus()->exists() ? ['cle' => 'accuses', 'libelle' => 'Accusés attendus'] : null,
                ['cle' => 'tous', 'libelle' => 'Tous'],
            ])),
        ];
    }

    /**
     * Détail d'un courrier : circuit d'annotations, réponses, actions possibles.
     * GET /api/courriers/{courrier}
     */
    public function show(Request $r, Courrier $courrier)
    {
        $u = $r->user();
        Gate::forUser($u)->authorize('view', $courrier);
        $courrier->load(['tiers', 'responsable', 'departement.responsable', 'auteur', 'annotations.auteur', 'annotations.departement', 'annotations.destinataire', 'origine', 'reponses']);
        $suivant = ['À traiter' => 'En cours', 'En cours' => 'Traité', 'Traité' => 'Classé', 'À envoyer' => 'Envoyé', 'Envoyé' => 'Classé'][$courrier->statut] ?? null;
        $image = $courrier->fichier && preg_match('/\.(jpe?g|png|webp)$/i', $courrier->fichier);

        return self::resume($courrier) + [
            'tiers_id' => $courrier->tiers_id, 'repondable' => $u->peut('courrier', 'w'),
            // Correction des informations (« Modifier ») : valeurs actuelles des champs modifiables
            'modifiable' => $u->peut('courrier', 'w'), 'correspondant_libre' => $courrier->correspondant,
            'date_document' => $courrier->date_document?->toDateString(), 'projet_id' => $courrier->projet_id,
            'reference_externe' => $courrier->reference_externe, 'mode' => $courrier->mode, 'instruction' => $courrier->instruction, 'notes' => $courrier->notes,
            'departement_id' => $courrier->departement_id, 'affecte_a' => $courrier->affecte_a, 'chef_service' => $courrier->departement?->responsable?->name,
            'enregistre_par' => $courrier->auteur?->name, 'enregistre_le' => $courrier->created_at->toDateString(),
            'copie_image' => $image ? "/courriers/{$courrier->id}/copie" : null,
            // Envoi et accusé de réception (courrier envoyé)
            'accuse_requis' => $courrier->accuse_requis, 'accuse_par' => $courrier->accuse_par, 'etat_accuse' => $courrier->etatAccuse(),
            'decharge_image' => $courrier->accuse_fichier && preg_match('/\.(jpe?g|png|webp)$/i', $courrier->accuse_fichier) ? "/courriers/{$courrier->id}/decharge" : null,
            'decharge' => (bool) $courrier->accuse_fichier,
            'accusable' => $courrier->estParti() && $courrier->traitablePar($u),
            'statuts' => Courrier::STATUTS[$courrier->sens], 'suivant' => $suivant,
            'traitable' => $courrier->traitablePar($u), 'annotable' => $courrier->annotablePar($u), 'reaffectable' => $courrier->reaffectablePar($u),
            'circuit' => $courrier->annotations->map(fn ($a) => [
                'type' => $a->type, 'mentions' => $a->mentions ? explode(' · ', $a->mentions) : [], 'texte' => $a->texte, 'statut' => $a->statut,
                'service' => $a->departement?->nom, 'destinataire' => $a->destinataire?->name,
                'auteur' => $a->auteur?->name, 'role' => $a->auteur?->libelleRole(), 'le' => $a->created_at->format('d/m/Y H:i'),
            ])->values(),
            'origine' => $courrier->origine ? ['id' => $courrier->origine->id, 'numero' => $courrier->origine->numero, 'objet' => $courrier->origine->objet] : null,
            'reponses' => $courrier->reponses->map(fn ($x) => ['id' => $x->id, 'numero' => $x->numero, 'objet' => $x->objet, 'statut' => $x->statut])->values(),
        ];
    }

    /**
     * Corrige les informations d'un courrier enregistré (mêmes règles que sur le web).
     * POST /api/courriers/{courrier}/modifier
     */
    public function modifier(Request $r, Courrier $courrier)
    {
        return ['ok' => true, 'modifie' => CourrierController::corriger($r, $courrier)];
    }

    /** Copie scannée (photo) du courrier, pour l'afficher dans l'application. */
    public function copie(Request $r, Courrier $courrier)
    {
        abort_unless($courrier->fichier && $courrier->visiblePar($r->user()), 404);

        return Storage::response($courrier->fichier, $courrier->fichier_nom ?? basename($courrier->fichier));
    }

    /** Enregistrement depuis le téléphone : la photo du courrier arrive dans le champ « justificatif » (format commun de l'application). */
    public function store(Request $r)
    {
        $regles = CourrierController::regles($r->input('sens'));
        $regles['justificatif'] = $regles['fichier'];
        unset($regles['fichier']);
        $d = $r->validate($regles, ['correspondant.required_without' => "Indiquez l'expéditeur ou le destinataire."]);
        unset($d['justificatif']);
        $d['confidentiel'] = $r->boolean('confidentiel');
        $c = CourrierController::enregistrer($d, $r->user(), $r->file('justificatif'));

        return response()->json(self::resume($c->load(['tiers', 'responsable', 'departement'])), 201);
    }

    /**
     * Change le statut ou les notes d'un courrier depuis le mobile.
     * POST /api/courriers/{courrier}/suivi
     */
    public function suivre(Request $r, Courrier $courrier)
    {
        $u = $r->user();
        Gate::forUser($u)->authorize('traiter', $courrier);
        $d = $r->validate(['statut' => ['required', Rule::in(Courrier::STATUTS[$courrier->sens])], 'notes' => 'nullable|string|max:3000',
            'envoye_le' => 'nullable|date|before_or_equal:'.today()->addDay()->toDateString()]);
        if (! array_key_exists('notes', $d)) {
            unset($d['notes']);
        }
        CourrierController::suivre($courrier, $d, $u);

        return $this->show($r, $courrier->fresh());
    }

    /**
     * Enregistre l'accusé de réception d'un courrier envoyé ; la photo de la décharge arrive dans « justificatif ».
     * POST /api/courriers/{courrier}/accuse
     */
    public function accuse(Request $r, Courrier $courrier)
    {
        $d = $r->validate(CourrierController::reglesAccuse('justificatif'));
        CourrierController::enregistrerAccuse($courrier, $d, $r->user(), $r->file('justificatif'));

        return $this->show($r, $courrier->fresh());
    }

    /** Décharge signée (photo) de l'accusé de réception, pour l'afficher dans l'application. */
    public function decharge(Request $r, Courrier $courrier)
    {
        abort_unless($courrier->accuse_fichier && $courrier->visiblePar($r->user()), 404);

        return Storage::response($courrier->accuse_fichier, $courrier->accuse_fichier_nom ?? basename($courrier->accuse_fichier));
    }

    /**
     * Annote ou réaffecte un courrier depuis le mobile.
     * POST /api/courriers/{courrier}/annoter
     */
    public function annoter(Request $r, Courrier $courrier)
    {
        $d = $r->validate(CourrierController::REGLES_ANNOTATION + ['mentions.*' => [Rule::in(CourrierAnnotation::MENTIONS)]]);
        $message = CourrierController::annoterCourrier($courrier, $d, $r->hasAny(['departement_id', 'affecte_a']), $r->user());

        return ['message' => $message] + $this->show($r, $courrier->fresh());
    }
}
