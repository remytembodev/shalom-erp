<?php

namespace App\Http\Controllers;

use App\Mail\MessageErp;
use App\Models\Courrier;
use App\Models\CourrierAnnotation;
use App\Models\Departement;
use App\Models\Projet;
use App\Models\Tiers;
use App\Models\User;
use App\Support\Erp;
use App\Support\Notifier;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Registre du courrier entrant et sortant. */
class CourrierController extends Controller
{
    /** Requête de base de la liste : courriers visibles par l'utilisateur, avec les filtres de l'écran. */
    private function filtre(Request $r)
    {
        $u = $r->user();

        return Courrier::visibles($u)->with(['tiers', 'responsable', 'departement'])->withCount('reponses')
            ->when($r->query('vue') === 'entrants', fn ($q) => $q->where('sens', 'entrant'))
            ->when($r->query('vue') === 'sortants', fn ($q) => $q->where('sens', 'sortant'))
            ->when($r->query('vue') === 'a_traiter', fn ($q) => $q->where(fn ($w) => $w->where(fn ($e) => $e->where('sens', 'entrant')->whereIn('statut', ['À traiter', 'En cours']))
                ->orWhere(fn ($s) => $s->where('sens', 'sortant')->where('statut', 'À envoyer'))))
            ->when($r->query('vue') === 'accuses', fn ($q) => $q->accusesAttendus())
            ->when($r->query('vue') === 'mes', fn ($q) => $q->where('affecte_a', $u->id))
            ->when($r->query('vue') === 'service', fn ($q) => $q->whereIn('departement_id', $this->mesServices($u)))
            ->when($r->filled('service'), fn ($q) => $q->where('departement_id', $r->service))
            ->when($r->filled('q'), function ($q) use ($r) {
                $c = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], trim($r->q)).'%';
                $q->where(fn ($w) => $w->where('objet', 'like', $c)->orWhere('numero', 'like', $c)->orWhere('reference_externe', 'like', $c)
                    ->orWhere('correspondant', 'like', $c)->orWhereHas('tiers', fn ($t) => $t->where('nom', 'like', $c)));
            })
            ->when($r->filled('type'), fn ($q) => $q->where('type', $r->type))
            ->when($r->filled('responsable'), fn ($q) => $q->where('affecte_a', $r->responsable))
            ->when($r->filled('du'), fn ($q) => $q->whereDate('date', '>=', $r->du))
            ->when($r->filled('au'), fn ($q) => $q->whereDate('date', '<=', $r->au))
            ->orderByDesc('date')->orderByDesc('id');
    }

    /** Services de l'utilisateur : celui dont il est membre et ceux qu'il dirige. */
    private function mesServices(User $u): array
    {
        return Departement::where('responsable_id', $u->id)->pluck('id')->push($u->departement_id)->filter()->unique()->values()->all();
    }

    /** Listes des formulaires : services et leurs membres, projets, types et modes. */
    private function listes(): array
    {
        return [
            'departements' => Departement::with(['responsable', 'membres' => fn ($q) => $q->where('actif', true)->orderBy('name')])->where('actif', true)->orderBy('nom')->get(),
            'utilisateurs' => User::where('actif', true)->orderBy('name')->get(['id', 'name', 'role']),
            'projets' => Projet::whereNotIn('statut', ['Terminé', 'Annulé'])->orderBy('nom')->get(['id', 'nom']),
        ];
    }

    /**
     * Registre du courrier (vues « confiés à moi », « mon service », etc.), ou export CSV si format=csv.
     * GET /courriers
     */
    public function index(Request $r)
    {
        if ($r->query('format') === 'csv') {
            return $this->export($r);
        }
        $u = $r->user();
        $base = Courrier::visibles($u);

        return view('courriers.index', $this->listes() + [
            // Fiche déjà choisie quand on enregistre un courrier depuis la fiche d'un prospect ou d'un client
            'tiersDefaut' => $r->filled('tiers') ? Tiers::find((int) $r->query('tiers')) : null,
            'courriers' => $this->filtre($r)->paginate(30)->withQueryString(),
            'compteurs' => [
                'tous' => (clone $base)->count(),
                'entrants' => (clone $base)->where('sens', 'entrant')->count(),
                'sortants' => (clone $base)->where('sens', 'sortant')->count(),
                'a_traiter' => (clone $base)->where(fn ($w) => $w->where(fn ($e) => $e->where('sens', 'entrant')->whereIn('statut', ['À traiter', 'En cours']))
                    ->orWhere(fn ($s) => $s->where('sens', 'sortant')->where('statut', 'À envoyer')))->count(),
                'accuses' => (clone $base)->accusesAttendus()->count(),
                'mes' => (clone $base)->where('affecte_a', $u->id)->whereIn('statut', ['À traiter', 'En cours', 'À envoyer'])->count(),
                'service' => ($s = $this->mesServices($u)) ? (clone $base)->whereIn('departement_id', $s)->whereIn('statut', ['À traiter', 'En cours'])->count() : null,
            ],
        ]);
    }

    /** Règles de validation d'un courrier, partagées avec l'API mobile ; dépendent du sens (reçu ou envoyé). */
    public static function regles(?string $sens): array
    {
        $demain = today()->addDay()->toDateString();

        return [
            'sens' => 'required|in:entrant,sortant',
            // Reçu le / envoyé le. Un courrier « À envoyer » n'est pas encore parti : il prend la date du jour au registre.
            'date' => ['nullable', 'required_unless:statut,À envoyer', 'date', 'before_or_equal:'.$demain],
            'envoye_le' => 'nullable|date|before_or_equal:'.$demain,
            'accuse_requis' => 'nullable|boolean',
            'date_document' => 'nullable|date',
            'reference_externe' => 'nullable|string|max:120',
            'tiers_id' => 'nullable|exists:tiers,id',
            'correspondant' => 'nullable|required_without:tiers_id|string|max:190',
            'objet' => 'required|string|max:255',
            'type' => ['required', Rule::in(Courrier::TYPES)],
            'mode' => ['nullable', Rule::in(Courrier::MODES)],
            'priorite' => ['nullable', Rule::in(Courrier::PRIORITES)],
            'confidentiel' => 'nullable|boolean',
            'statut' => ['nullable', Rule::in(Courrier::STATUTS[$sens] ?? [])],
            'affecte_a' => 'nullable|exists:users,id',
            'departement_id' => 'nullable|exists:departements,id',
            'instruction' => 'nullable|string|max:2000',
            'echeance' => 'nullable|date',
            'projet_id' => 'nullable|exists:projets,id',
            'reponse_a' => 'nullable|exists:courriers,id',
            'notes' => 'nullable|string|max:3000',
            'fichier' => 'nullable|file|max:10240|mimes:pdf,png,jpg,jpeg,webp,doc,docx',
        ];
    }

    /**
     * Enregistre un courrier reçu ou envoyé (numéro CE-/CS- attribué automatiquement), éventuellement en réponse à un autre.
     * POST /courriers
     */
    public function store(Request $r)
    {
        $d = $r->validate(self::regles($r->input('sens')), [
            'correspondant.required_without' => "Indiquez l'expéditeur ou le destinataire : une fiche existante ou un nom.",
        ], ['correspondant' => 'correspondant']);
        $d['confidentiel'] = $r->boolean('confidentiel');
        $c = self::enregistrer($d, $r->user(), $r->file('fichier'));

        return redirect("/courriers/{$c->id}")->with('ok', "Courrier {$c->numero} enregistré.");
    }

    /** Enregistre un courrier (web et mobile) : numéro, orientation, trace dans le circuit, avertissement du responsable. */
    public static function enregistrer(array $d, User $u, ?UploadedFile $fichier = null): Courrier
    {
        $origine = isset($d['reponse_a']) ? Courrier::find($d['reponse_a']) : null;
        abort_if($origine && ! $origine->visiblePar($u), 403);
        // Réponse envoyée à un courrier reçu, ou réponse reçue à un courrier envoyé : jamais dans le même sens
        if ($origine && $origine->sens === $d['sens']) {
            throw ValidationException::withMessages(['reponse_a' => $origine->sens === 'entrant'
                ? 'La réponse à un courrier reçu est un courrier envoyé.' : 'La réponse à un courrier envoyé est un courrier reçu.']);
        }

        self::orienter($d);
        unset($d['fichier']);
        $d['confidentiel'] = (bool) ($d['confidentiel'] ?? false);
        $d['priorite'] ??= 'Normale';
        $d['statut'] ??= $d['sens'] === 'entrant' ? 'À traiter' : 'Envoyé';
        $d['user_id'] = $u->id;
        self::preparerEnvoi($d);
        if ($fichier) {
            $d['fichier'] = $fichier->store('courriers');
            $d['fichier_nom'] = $fichier->getClientOriginalName();
        }

        $c = DB::transaction(function () use ($d, $origine, $u) {
            $c = Courrier::create($d + ['numero' => Courrier::prochainNumero($d['sens'], (int) substr($d['date'], 0, 4))]);
            if ($c->departement_id || $c->affecte_a || $c->instruction) {
                $c->tracer($c->departement_id ? 'transfert' : 'imputation', $u, [
                    'texte' => $c->instruction, 'departement_id' => $c->departement_id, 'affecte_a' => $c->affecte_a, 'statut' => $c->statut]);
            }
            // Une réponse envoyée clôt le traitement du courrier reçu
            if ($origine && $c->sens === 'sortant' && in_array($origine->statut, ['À traiter', 'En cours'], true)) {
                $origine->update(['statut' => 'Traité', 'traite_le' => today()]);
            }
            // Une réponse reçue confirme l'envoi du courrier parti
            if ($origine && $c->sens === 'entrant' && $origine->statut === 'À envoyer') {
                $origine->update(['statut' => 'Envoyé', 'traite_le' => $origine->traite_le ?? today()]);
            }

            return $c;
        });
        Erp::journal('Enregistrement de courrier', 'courrier', $c->id, $c->numero.' · '.$c->objet);
        self::prevenir($c, $u);

        return $c;
    }

    /**
     * Date d'envoi et accusé de réception à l'enregistrement :
     * - courrier reçu : ni date d'envoi ni accusé ;
     * - courrier « À envoyer » : inscrit au registre à la date du jour, accusé de réception obligatoire ;
     * - courrier déjà parti : la date saisie est la date d'envoi, l'accusé de réception est facultatif.
     */
    private static function preparerEnvoi(array &$d): void
    {
        if ($d['sens'] === 'entrant') {
            $d['envoye_le'] = null;
            $d['accuse_requis'] = false;
        } elseif ($d['statut'] === 'À envoyer') {
            $d['date'] = $d['date'] ?? today()->toDateString();
            $d['envoye_le'] = null;
            $d['accuse_requis'] = true;
        } else {
            $d['envoye_le'] = $d['date'];
            $d['accuse_requis'] = (bool) ($d['accuse_requis'] ?? false);
        }
    }

    /**
     * Fiche d'un courrier : copie, circuit d'annotations, réponses liées.
     * GET /courriers/{courrier}
     */
    public function show(Request $r, Courrier $courrier)
    {
        Gate::authorize('view', $courrier);
        $courrier->load(['tiers', 'responsable', 'auteur', 'projet', 'origine', 'reponses', 'departement.responsable', 'annotations.auteur', 'annotations.departement', 'annotations.destinataire']);

        return view('courriers.show', $this->listes() + ['c' => $courrier]);
    }

    /**
     * Fait avancer le traitement (statut, notes) ; la modification complète exige le droit en écriture.
     * POST /courriers/{courrier}
     */
    public function update(Request $r, Courrier $courrier)
    {
        $u = $r->user();
        Gate::forUser($u)->authorize('traiter', $courrier);
        $ecrire = $u->peut('courrier', 'w');
        $d = $r->validate([
            'statut' => ['required', Rule::in(Courrier::STATUTS[$courrier->sens])],
            'notes' => 'nullable|string|max:3000',
            'envoye_le' => 'nullable|date|before_or_equal:'.today()->addDay()->toDateString(),
        ] + ($ecrire ? [
            'echeance' => 'nullable|date', 'priorite' => ['required', Rule::in(Courrier::PRIORITES)], 'confidentiel' => 'nullable|boolean',
        ] : []));
        if ($ecrire) {
            $d['confidentiel'] = $r->boolean('confidentiel');
        }
        self::suivre($courrier, $d, $u);

        return back()->with('ok', 'Courrier mis à jour.');
    }

    /**
     * Corrige les informations d'un courrier déjà enregistré (date, correspondant, objet, références, projet…).
     * Le numéro et le sens ne changent pas ; les champs modifiés sont inscrits dans le circuit.
     * POST /courriers/{courrier}/modifier
     */
    public function modifier(Request $r, Courrier $courrier)
    {
        $changes = self::corriger($r, $courrier);

        return redirect("/courriers/{$courrier->id}")->with('ok', $changes ? 'Courrier modifié.' : 'Aucune modification.');
    }

    /** Applique la correction (partagé avec l'API mobile) ; renvoie la liste des champs modifiés. */
    public static function corriger(Request $r, Courrier $courrier): array
    {
        $u = $r->user();
        abort_unless($u->peut('courrier', 'w') && $courrier->visiblePar($u), 403);
        $regles = array_intersect_key(self::regles($courrier->sens), array_flip(self::MODIFIABLES));
        $d = $r->validate($regles, ['correspondant.required_without' => "Indiquez l'expéditeur ou le destinataire : une fiche existante ou un nom."]);
        if ($courrier->sens !== 'entrant') {
            unset($d['instruction']);
        }
        // La date d'envoi ne se corrige que sur un courrier parti, et seulement si elle est transmise
        if (! $courrier->estParti() || ! $r->filled('envoye_le')) {
            unset($d['envoye_le']);
        } elseif ($courrier->accuse_le && $d['envoye_le'] > $courrier->accuse_le->toDateString()) {
            throw ValidationException::withMessages(['envoye_le' => "La date d'envoi ne peut pas suivre la date de réception par le destinataire."]);
        }
        $d += array_fill_keys(array_diff(self::MODIFIABLES, ['instruction', 'envoye_le']), null);
        $courrier->fill($d);
        $changes = array_keys($courrier->getDirty());
        if ($changes) {
            $courrier->save();
            $noms = ['date' => 'date', 'type' => 'type', 'tiers_id' => 'correspondant', 'correspondant' => 'correspondant', 'objet' => 'objet',
                'reference_externe' => 'référence', 'date_document' => 'date du document', 'mode' => 'mode', 'projet_id' => 'projet', 'instruction' => 'consigne', 'envoye_le' => "date d'envoi"];
            $courrier->tracer('modification', $u, ['texte' => 'Modifié : '.collect($changes)->map(fn ($c) => $noms[$c] ?? $c)->unique()->implode(', ').'.']);
            Erp::journal('Modification de courrier', 'courrier', $courrier->id, $courrier->numero.' · '.implode(', ', $changes));
        }

        return $changes;
    }

    /** Champs qu'on peut corriger après l'enregistrement. */
    private const MODIFIABLES = ['date', 'type', 'tiers_id', 'correspondant', 'objet', 'reference_externe', 'date_document', 'mode', 'projet_id', 'instruction', 'envoye_le'];

    /** Fait avancer un courrier : statut, notes ; le changement d'état est inscrit dans le circuit. */
    public static function suivre(Courrier $courrier, array $d, User $u): void
    {
        if (in_array($d['statut'], ['Traité', 'Envoyé', 'Classé'], true) && ! $courrier->traite_le) {
            $d['traite_le'] = today();
        }
        if ($courrier->sens !== 'sortant') {
            unset($d['envoye_le']);
        } elseif ($d['statut'] === 'À envoyer') {
            // Retour en « À envoyer » : impossible une fois la réception confirmée par le destinataire
            if ($courrier->accuse_le) {
                throw ValidationException::withMessages(['statut' => 'Ce courrier a déjà été reçu par son destinataire (accusé de réception enregistré).']);
            }
            $d['envoye_le'] = null;
        } else {
            // Le courrier part : jour d'envoi indiqué, sinon aujourd'hui ; une date déjà connue n'est pas effacée
            $d['envoye_le'] = ($d['envoye_le'] ?? null) ?: ($courrier->envoye_le?->toDateString() ?? today()->toDateString());
        }
        $ancienStatut = $courrier->statut;
        $courrier->update($d);
        if ($courrier->statut !== $ancienStatut) {
            $courrier->tracer('statut', $u, ['statut' => $courrier->statut]);
        }
        Erp::journal('Suivi de courrier', 'courrier', $courrier->id, $courrier->numero.' · '.$courrier->statut);
    }

    /** Annotation de la hiérarchie, avec ou sans réaffectation à un service et à une personne. */
    public const REGLES_ANNOTATION = [
        'mentions' => 'nullable|array', 'mentions.*' => 'string',
        'texte' => 'nullable|string|max:2000',
        'departement_id' => 'nullable|exists:departements,id',
        'affecte_a' => 'nullable|exists:users,id',
        'echeance' => 'nullable|date',
    ];

    /**
     * La hiérarchie annote le courrier et peut le réaffecter à un service ou à une personne.
     * POST /courriers/{courrier}/annoter
     */
    public function annoter(Request $r, Courrier $courrier)
    {
        $u = $r->user();
        Gate::forUser($u)->authorize('reaffecter', $courrier);
        $d = $r->validate(self::REGLES_ANNOTATION + ['mentions.*' => [Rule::in(CourrierAnnotation::MENTIONS)]]);

        return back()->with('ok', self::annoterCourrier($courrier, $d, $r->hasAny(['departement_id', 'affecte_a']), $u));
    }

    /**
     * Annotation de la hiérarchie et/ou réaffectation (web et mobile). Renvoie le message de confirmation.
     * $avecAffectation : la demande contient un choix de service ou de personne (sinon le courrier reste où il est).
     */
    public static function annoterCourrier(Courrier $courrier, array $d, bool $avecAffectation, User $u): string
    {
        Gate::forUser($u)->authorize('reaffecter', $courrier);
        $annoter = $courrier->annotablePar($u);
        $d['mentions'] = array_values(array_intersect($d['mentions'] ?? [], CourrierAnnotation::MENTIONS));
        $mentions = $annoter ? implode(' · ', $d['mentions'] ?? []) : '';
        $texte = trim((string) ($d['texte'] ?? ''));
        // Sans champ d'affectation dans la demande, le courrier reste où il est
        $nouveau = $avecAffectation
            ? ['departement_id' => $d['departement_id'] ?? null, 'affecte_a' => $d['affecte_a'] ?? null]
            : ['departement_id' => $courrier->departement_id, 'affecte_a' => $courrier->affecte_a];
        if ($avecAffectation) {
            self::orienter($nouveau, $courrier);
        }
        $transfert = (int) $nouveau['departement_id'] !== (int) $courrier->departement_id;
        $imputation = (int) $nouveau['affecte_a'] !== (int) $courrier->affecte_a;
        if (! $annoter && ! $transfert && ! $imputation) {
            throw ValidationException::withMessages(['departement_id' => 'Choisissez un autre service ou une autre personne.']);
        }
        if ($mentions === '' && $texte === '' && ! $transfert && ! $imputation) {
            throw ValidationException::withMessages(['texte' => 'Cochez une mention, écrivez une annotation ou réaffectez le courrier.']);
        }

        DB::transaction(function () use ($courrier, $u, $nouveau, $mentions, $texte, $transfert, $imputation, $d) {
            $maj = $nouveau + ['instruction' => trim($mentions.($mentions && $texte ? ' — ' : '').$texte) ?: $courrier->instruction];
            if (! empty($d['echeance'])) {
                $maj['echeance'] = $d['echeance'];
            }
            // Un courrier réaffecté repart en traitement s'il avait été clos
            if (($transfert || $imputation) && $courrier->sens === 'entrant' && in_array($courrier->statut, ['Traité', 'Classé'], true)) {
                $maj['statut'] = 'En cours';
                $maj['traite_le'] = null;
            }
            if (str_contains($mentions, 'Urgent')) {
                $maj['priorite'] = 'Urgente';
            }
            $courrier->update($maj);
            $courrier->tracer($transfert ? 'transfert' : ($imputation ? 'imputation' : 'annotation'), $u, [
                'mentions' => $mentions ?: null, 'texte' => $texte ?: null,
                'departement_id' => $transfert ? $courrier->departement_id : null, 'affecte_a' => $imputation || $transfert ? $courrier->affecte_a : null,
                'statut' => $courrier->statut,
            ]);
        });
        Erp::journal('Annotation de courrier', 'courrier', $courrier->id, $courrier->numero.($transfert ? ' · transmis au service '.$courrier->departement?->nom : '').($mentions ? ' · '.$mentions : ''));
        if ($imputation || $transfert) {
            self::prevenir($courrier, $u);
        }

        return $transfert ? 'Courrier transmis au service '.$courrier->fresh('departement')->departement?->nom.'.' : ($imputation ? 'Courrier réaffecté.' : 'Annotation ajoutée.');
    }

    /**
     * Cohérence service / personne : la personne choisie doit appartenir au service ;
     * un courrier envoyé à un service sans personne désignée revient au chef de ce service.
     */
    public static function orienter(array &$d, ?Courrier $courrier = null): void
    {
        $service = ! empty($d['departement_id']) ? Departement::find($d['departement_id']) : null;
        if (! $service) {
            $d['departement_id'] = null;

            return;
        }
        if (! empty($d['affecte_a'])) {
            if (! $service->comprend((int) $d['affecte_a'])) {
                throw ValidationException::withMessages(['affecte_a' => 'Cette personne ne fait pas partie du service '.$service->nom.'.']);
            }
        } else {
            $d['affecte_a'] = $service->responsable_id;
        }
    }

    /** Règles de l'accusé de réception (web et mobile ; la décharge arrive dans « fichier » ou « justificatif »). */
    public static function reglesAccuse(string $champFichier = 'fichier'): array
    {
        return [
            'accuse_le' => 'required|date|before_or_equal:'.today()->addDay()->toDateString(),
            'accuse_par' => 'nullable|string|max:120',
            $champFichier => 'nullable|file|max:10240|mimes:pdf,png,jpg,jpeg,webp',
        ];
    }

    /**
     * Enregistre (ou corrige) l'accusé de réception d'un courrier envoyé.
     * POST /courriers/{courrier}/accuse
     */
    public function accuse(Request $r, Courrier $courrier)
    {
        $d = $r->validate(self::reglesAccuse());
        self::enregistrerAccuse($courrier, $d, $r->user(), $r->file('fichier'));

        return back()->with('ok', 'Accusé de réception enregistré.');
    }

    /**
     * Le destinataire a confirmé la réception : date, nom de la personne qui a reçu, décharge signée (facultative).
     * Seulement pour un courrier envoyé et déjà parti ; la réception ne peut pas précéder l'envoi.
     */
    public static function enregistrerAccuse(Courrier $courrier, array $d, User $u, ?UploadedFile $decharge = null): void
    {
        Gate::forUser($u)->authorize('traiter', $courrier);
        if ($courrier->sens !== 'sortant') {
            throw ValidationException::withMessages(['accuse_le' => "L'accusé de réception concerne un courrier envoyé."]);
        }
        if (! $courrier->estParti()) {
            throw ValidationException::withMessages(['accuse_le' => "Marquez d'abord le courrier comme envoyé."]);
        }
        $depart = $courrier->envoye_le ?? $courrier->date;
        if ($d['accuse_le'] < $depart->toDateString()) {
            throw ValidationException::withMessages(['accuse_le' => "La réception ne peut pas précéder l'envoi (parti le ".jour($depart).').']);
        }
        $correction = (bool) $courrier->accuse_le;
        $maj = ['accuse_requis' => true, 'accuse_le' => $d['accuse_le'], 'accuse_par' => trim((string) ($d['accuse_par'] ?? '')) ?: null];
        if ($decharge) {
            $maj['accuse_fichier'] = $decharge->store('courriers');
            $maj['accuse_fichier_nom'] = $decharge->getClientOriginalName();
        }
        DB::transaction(function () use ($courrier, $maj, $u, $correction) {
            $courrier->update($maj);
            $courrier->tracer('accuse', $u, ['texte' => ($correction ? 'Accusé de réception corrigé : reçu le ' : 'Reçu par le destinataire le ')
                .jour($courrier->accuse_le).($courrier->accuse_par ? ', par '.$courrier->accuse_par : '').'.']);
        });
        Erp::journal('Accusé de réception de courrier', 'courrier', $courrier->id, $courrier->numero.' · reçu le '.$courrier->accuse_le->format('d/m/Y'));
    }

    /**
     * Affiche la décharge signée (accusé de réception) d'un courrier envoyé.
     * GET /courriers/{courrier}/accuse
     */
    public function decharge(Request $r, Courrier $courrier)
    {
        abort_unless($courrier->accuse_fichier && $courrier->visiblePar($r->user()), 404);

        return Storage::response($courrier->accuse_fichier, $courrier->accuse_fichier_nom ?? basename($courrier->accuse_fichier));
    }

    /**
     * Affiche la copie scannée du courrier (contrôle de visibilité).
     * GET /courriers/{courrier}/fichier
     */
    public function fichier(Request $r, Courrier $courrier)
    {
        abort_unless($courrier->fichier && $courrier->visiblePar($r->user()), 404);

        return Storage::response($courrier->fichier, $courrier->fichier_nom ?? basename($courrier->fichier));
    }

    /**
     * Joint ou remplace la copie scannée d'un courrier.
     * POST /courriers/{courrier}/fichier
     */
    public function joindre(Request $r, Courrier $courrier)
    {
        Gate::authorize('traiter', $courrier);
        $r->validate(['fichier' => 'required|file|max:10240|mimes:pdf,png,jpg,jpeg,webp,doc,docx']);
        $f = $r->file('fichier');
        $courrier->update(['fichier' => $f->store('courriers'), 'fichier_nom' => $f->getClientOriginalName()]);
        Erp::journal('Pièce jointe de courrier', 'courrier', $courrier->id, $courrier->numero);

        return back()->with('ok', 'Copie du courrier jointe.');
    }

    /** Export CSV de la liste filtrée. */
    private function export(Request $r)
    {
        $lignes = $this->filtre($r)->get();

        return response()->streamDownload(function () use ($lignes) {
            $f = fopen('php://output', 'w');
            fwrite($f, "\u{FEFF}");
            fputcsv($f, ['Numéro', 'Sens', 'Date', 'Correspondant', 'Objet', 'Type', 'Référence', 'Priorité', 'Statut', 'Responsable', 'Échéance', 'Traité le', 'Envoyé le', 'Accusé de réception'], ';');
            foreach ($lignes as $c) {
                fputcsv($f, [$c->numero, $c->sens === 'entrant' ? 'Entrant' : 'Sortant', $c->date->format('d/m/Y'), $c->nomCorrespondant(), $c->objet, $c->type,
                    $c->reference_externe, $c->priorite, $c->statut, $c->responsable?->name, $c->echeance?->format('d/m/Y'), $c->traite_le?->format('d/m/Y'),
                    $c->envoye_le?->format('d/m/Y'), $c->etatAccuse()], ';');
            }
            fclose($f);
        }, 'registre-courrier.csv', ['Content-Type' => 'text/csv; charset=utf-8']);
    }

    /** Prévient la personne chargée du courrier (e-mail ou WhatsApp, selon ses préférences). */
    public static function prevenir(Courrier $c, User $auteur): void
    {
        if (! $c->affecte_a || $c->affecte_a === $auteur->id || $c->sens !== 'entrant') {
            return;
        }
        $resp = User::find($c->affecte_a);
        if (! $resp) {
            return;
        }
        $lignes = $c->confidentiel ? ['Courrier confidentiel : son contenu est visible uniquement dans Ekenge Pilote.'] : array_filter([
            'De : '.$c->nomCorrespondant(), 'Objet : '.$c->objet, 'Priorité : '.$c->priorite,
            $c->echeance ? 'Réponse attendue avant le '.jour($c->echeance) : null,
            $c->instruction ? 'Annotation : '.$c->instruction : null,
        ]);
        $service = $c->departement_id ? Departement::find($c->departement_id)?->nom : null;
        Notifier::utilisateur($resp, new MessageErp(
            "Courrier à traiter : {$c->numero}", "{$auteur->name} vous a confié le courrier {$c->numero}".($service ? " (service {$service})" : '').'.',
            ['Courrier' => array_values($lignes)], Notifier::url("/courriers/{$c->id}"), 'Ouvrir le courrier'));
    }
}
