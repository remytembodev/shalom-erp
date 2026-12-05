<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Controllers\DemandeController;
use App\Http\Controllers\PlanningController;
use App\Http\Controllers\ProjetController;
use App\Http\Controllers\RechercheController;
use App\Http\Controllers\TacheController;
use App\Http\Middleware\DeconnexionInactivite;
use App\Models\Categorie;
use App\Models\Courrier;
use App\Models\CourrierAnnotation;
use App\Models\Demande;
use App\Models\Departement;
use App\Models\Interaction;
use App\Models\Intervention;
use App\Models\Projet;
use App\Models\Relance;
use App\Models\Tache;
use App\Models\Tiers;
use App\Models\User;
use App\Support\Confidentialite;
use App\Support\Connexion;
use App\Support\DeuxFacteurs;
use App\Support\Erp;
use App\Support\Notifier;
use App\Support\Permissions;
use App\Support\TableauDeBord;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** API de l'application mobile (authentification par jeton Sanctum). */
class MobileController extends Controller
{
    /** Profil envoyé au mobile : identité, droits, et indicateur de l'onglet « Mes tâches ». */
    private static function profil(User $u): array
    {
        return ['id' => $u->id, 'nom' => $u->name, 'email' => $u->email, 'role' => $u->role, 'role_libelle' => $u->libelleRole(),
            'droits' => Permissions::droits($u->role),
            'confidentialite' => Confidentialite::acceptee($u),
            // Onglet « Mes tâches » pour qui reçoit des tâches sans avoir accès aux projets
            'taches' => $u->role === 'technicien' || Tache::where('responsable_id', $u->id)->exists(),
            'interventions' => $u->peut('maintenance') || Intervention::where('technicien_id', $u->id)->exists(),
            // Déconnexion de l'application après ce nombre de minutes sans activité
            'inactivite' => DeconnexionInactivite::minutes()];
    }

    /**
     * Connexion du mobile : renvoie un jeton Sanctum (code 2FA demandé si elle est active).
     * POST /api/connexion
     */
    public function connexion(Request $r)
    {
        [$u, $erreur] = Connexion::tenter($r->input('email'), $r->input('password'));
        if (! $u) {
            return response()->json(['message' => $erreur], 422);
        }
        if (DeuxFacteurs::obligatoire($u) && ! DeuxFacteurs::actif($u)) {
            return response()->json(['message' => "Activez d'abord la double authentification depuis la version web (Ma sécurité)."], 422);
        }
        if (DeuxFacteurs::actif($u)) {
            if (! $r->filled('code')) {
                return response()->json(['message' => "Saisissez le code à 6 chiffres de votre application d'authentification.", 'code_requis' => true], 422);
            }
            if (! DeuxFacteurs::valider($u, $r->input('code'))) {
                $verrou = Connexion::echecCode($u);

                return response()->json(['message' => $verrou ? Connexion::MSG_ATTENDRE : 'Code incorrect.', 'code_requis' => ! $verrou], 422);
            }
            Connexion::reussite($u);
        }
        Erp::journal('Connexion mobile', 'utilisateur', $u->id);

        return self::sessionMobile($u, (string) $r->input('appareil', 'mobile'));
    }

    /** Ouvre une session mobile (jeton de 30 jours) ; partagé avec la connexion par empreinte. */
    public static function sessionMobile(User $u, string $appareil): array
    {
        return ['token' => $u->createToken(mb_substr($appareil, 0, 60), ['*'], now()->addDays(30))->plainTextToken,
            'utilisateur' => self::profil($u), 'entreprise' => Erp::param('entreprise')];
    }

    /**
     * Supprime le jeton du téléphone.
     * POST /api/deconnexion
     */
    public function deconnexion(Request $r)
    {
        $r->user()->currentAccessToken()->delete();

        return ['ok' => true];
    }

    /**
     * Profil et droits à jour (relus à chaque ouverture de l'application).
     * GET /api/moi
     */
    public function moi(Request $r)
    {
        return ['utilisateur' => self::profil($r->user()), 'entreprise' => Erp::param('entreprise')];
    }

    /**
     * Tableau de bord du mobile (mêmes données que le web).
     * GET /api/tableau-de-bord
     */
    public function tableauDeBord(Request $r)
    {
        return TableauDeBord::pour($r->user(), (string) $r->query('periode', 'mois'));
    }

    /**
     * Listes de référence pour les formulaires du mobile, limitées aux droits de l'utilisateur.
     * GET /api/reference
     */
    public function reference(Request $r)
    {
        $u = $r->user();

        return [
            'origines' => Tiers::ORIGINES, 'types_interaction' => Interaction::TYPES, 'postes' => Projet::POSTES, 'devises' => Erp::DEVISES,
            'statuts_tache' => Tache::STATUTS, 'seuil_validation_usd' => (float) Erp::param('seuil_validation_usd'),
            'categories' => Categorie::where('sens', 'depense')->orderBy('nom')->get(['id', 'nom']),
            'projets' => $u->peut('demandes') ? Projet::whereNotIn('statut', ['Terminé', 'Annulé'])->orderBy('nom')->get()
                ->filter(fn ($p) => $p->modifiablePar($u) || $u->peut('tresorerie', 'w'))->map(fn ($p) => ['id' => $p->id, 'nom' => $p->nom])->values() : [],
            // Courrier : listes pour l'enregistrement et l'annotation, organigramme pour la réaffectation
            'courrier' => $u->peut('courrier') ? [
                // L'organigramme (services et membres) ne sert qu'à qui peut orienter ou réaffecter un courrier
                'types' => Courrier::TYPES, 'modes' => Courrier::MODES, 'mentions' => CourrierAnnotation::MENTIONS,
                'services' => ! ($u->peut('courrier', 'w') || in_array($u->role, Courrier::VOIENT_CONFIDENTIEL, true) || Departement::where('responsable_id', $u->id)->exists()) ? [] : Departement::with(['responsable', 'membres' => fn ($q) => $q->where('actif', true)->orderBy('name')])->where('actif', true)->orderBy('nom')->get()
                    ->map(fn ($d) => ['id' => $d->id, 'nom' => $d->nom, 'chef' => $d->responsable?->name,
                        'personnes' => collect([$d->responsable])->filter()->merge($d->membres)->unique('id')->map(fn ($x) => ['id' => $x->id, 'nom' => $x->name])->values()])->values(),
            ] : null,
        ];
    }

    // --- Prospects ---
    private static function tiers(Tiers $t): array
    {
        return ['id' => $t->id, 'type' => $t->type, 'nom' => $t->nom, 'contact' => $t->contact, 'telephone' => $t->telephone, 'email' => $t->email,
            'adresse' => $t->adresse, 'secteur' => $t->secteur, 'origine' => $t->origine, 'commercial' => $t->commercial?->name];
    }

    /**
     * Liste des prospects et clients visibles (100 au plus), avec recherche.
     * GET /api/prospects
     */
    public function prospects(Request $r)
    {
        return Tiers::visibles($r->user())->with('commercial')->whereIn('type', ['prospect', 'client'])
            ->when($r->filled('q'), fn ($q) => $q->where(fn ($w) => $w->where('nom', 'like', '%'.$r->q.'%')->orWhere('telephone', 'like', '%'.$r->q.'%')->orWhere('contact', 'like', '%'.$r->q.'%')))
            ->when($r->boolean('miens'), fn ($q) => $q->where('commercial_id', $r->user()->id))
            ->orderByDesc('id')->limit(100)->get()->map(fn ($t) => self::tiers($t));
    }

    /**
     * Crée une fiche depuis le terrain (avec détection des doublons).
     * POST /api/prospects
     */
    public function creerProspect(Request $r)
    {
        $d = $r->validate(['nom' => 'required|string|max:190', 'contact' => 'nullable|string|max:190', 'telephone' => 'nullable|string|max:40',
            'email' => 'nullable|email|max:190', 'adresse' => 'nullable|string|max:250', 'secteur' => 'nullable|string|max:120', 'origine' => 'nullable|string|max:120']);
        $d['telephone'] = isset($d['telephone']) ? preg_replace('/[^\d+]/', '', $d['telephone']) : null;
        $d['email'] = isset($d['email']) ? mb_strtolower($d['email']) : null;
        $doublon = Tiers::where(function ($q) use ($d) {
            $q->whereRaw('LOWER(nom) = ?', [mb_strtolower($d['nom'])]);
            if ($d['telephone']) {
                $q->orWhere('telephone', $d['telephone']);
            }
            if ($d['email']) {
                $q->orWhere('email', $d['email']);
            }
        })->first();
        if ($doublon && ! $r->boolean('forcer')) {
            return response()->json(['message' => "Doublon possible : « {$doublon->nom} » existe déjà.", 'doublon' => self::tiers($doublon)], 409);
        }
        $t = Tiers::create($d + ['type' => 'prospect', 'commercial_id' => $r->user()->id]);
        Erp::journal('Création de tiers (mobile)', 'tiers', $t->id, $t->nom);

        return response()->json(self::tiers($t), 201);
    }

    /**
     * Détail d'une fiche : échanges, relances, opportunités.
     * GET /api/prospects/{tiers}
     */
    public function prospect(Request $r, Tiers $tiers)
    {
        abort_unless($tiers->visiblePar($r->user()), 403);
        $tiers->load(['commercial', 'opportunites', 'interactions.user', 'relances']);

        return self::tiers($tiers) + [
            'modifiable' => $tiers->modifiablePar($r->user()),
            'opportunites' => $tiers->opportunites->map(fn ($o) => ['id' => $o->id, 'titre' => $o->titre, 'montant' => $o->montant, 'devise' => $o->devise, 'etape' => $o->etape]),
            'interactions' => $tiers->interactions->take(30)->map(fn ($i) => ['id' => $i->id, 'type' => $i->type, 'date' => $i->date->toDateString(), 'compte_rendu' => $i->compte_rendu, 'auteur' => $i->user?->name])->values(),
            'relances' => $tiers->relances->where('fait', false)->map(fn ($x) => ['id' => $x->id, 'libelle' => $x->libelle, 'echeance' => $x->echeance->toDateString(), 'retard' => $x->enRetard()])->values(),
        ];
    }

    /**
     * Ajoute un échange à une fiche.
     * POST /api/prospects/{tiers}/interactions
     */
    public function interaction(Request $r, Tiers $tiers)
    {
        abort_unless($tiers->modifiablePar($r->user()), 403);
        $d = $r->validate(['type' => 'required|in:'.implode(',', Interaction::TYPES), 'date' => 'nullable|date', 'compte_rendu' => 'required|string|max:5000']);
        $d['date'] ??= today()->toDateString();
        $tiers->interactions()->create($d + ['user_id' => $r->user()->id]);

        return response()->json(['ok' => true], 201);
    }

    /**
     * Planifie une relance.
     * POST /api/prospects/{tiers}/relances
     */
    public function relance(Request $r, Tiers $tiers)
    {
        abort_unless($tiers->modifiablePar($r->user()), 403);
        $d = $r->validate(['libelle' => 'required|string|max:190', 'echeance' => 'required|date']);
        $tiers->relances()->create($d + ['user_id' => $r->user()->id]);

        return response()->json(['ok' => true], 201);
    }

    /**
     * Marque une relance comme faite.
     * POST /api/relances/{relance}/fait
     */
    public function relanceFaite(Request $r, Relance $relance)
    {
        abort_unless($relance->tiers->modifiablePar($r->user()), 403);
        $relance->update(['fait' => true]);

        return ['ok' => true];
    }

    // --- Demandes de dépense ---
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
    public function creerDemande(Request $r)
    {
        return response()->json(self::demande(DemandeController::creer($r->validate(DemandeController::REGLES + DemandeController::REGLE_JUSTIFICATIF), $r->user(), $r->file('justificatif'))->load(['projet', 'demandeur'])), 201);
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

    // --- Projets ---
    public function projets(Request $r)
    {
        return Projet::with(['tiers', 'taches', 'budgets'])->whereNotIn('statut', ['Annulé'])->orderByDesc('id')->get()->filter->visiblePar($r->user())
            ->map(fn ($p) => ['id' => $p->id, 'nom' => $p->nom, 'client' => $p->tiers?->nom, 'statut' => $p->statut, 'avancement' => $p->avancement(),
                'retards' => $p->taches->filter->enRetard()->count(), 'fin' => $p->fin?->toDateString()])->values();
    }

    /**
     * Détail d'un projet visible ; chiffres financiers seulement avec le droit finances_projets.
     * GET /api/projets/{projet}
     */
    public function projet(Request $r, Projet $projet)
    {
        $projet->load(['tiers', 'chef', 'phases', 'taches.responsable', 'taches.precedente', 'jalons', 'budgets', 'factures']);
        $u = $r->user();
        abort_unless($projet->visiblePar($u), 403);
        $modifiable = $projet->modifiablePar($u);
        $d = ['id' => $projet->id, 'nom' => $projet->nom, 'client' => $projet->tiers?->nom, 'chef' => $projet->chef?->name, 'statut' => $projet->statut,
            'description' => $projet->description, 'debut' => $projet->debut?->toDateString(), 'fin' => $projet->fin?->toDateString(), 'avancement' => $projet->avancement(),
            'taches' => $projet->taches->sortBy('echeance')->map(fn ($t) => ['id' => $t->id, 'titre' => $t->titre, 'statut' => $t->statut, 'priorite' => $t->priorite,
                'debut' => $t->debut?->toDateString(), 'depend_de' => $t->depend_de, 'bloquee' => $t->bloquee(), 'phase' => $projet->phases->firstWhere('id', $t->phase_id)?->nom,
                'echeance' => $t->echeance?->toDateString(), 'retard' => $t->enRetard(), 'responsable' => $t->responsable?->name,
                'modifiable' => $modifiable || $t->responsable_id === $u->id])->values(),
            'jalons' => $projet->jalons->map(fn ($j) => ['id' => $j->id, 'nom' => $j->nom, 'echeance' => $j->echeance?->toDateString(), 'atteint' => $j->atteint])->values(),
            'modifiable' => $modifiable,
        ];
        // Pour ajouter une tâche : phases du projet et personnes à qui la confier
        if ($modifiable) {
            $d['phases'] = $projet->phases->map(fn ($ph) => ['id' => $ph->id, 'nom' => $ph->nom])->values();
            $d['equipe'] = User::where('actif', true)->orderBy('name')->get(['id', 'name'])->map(fn ($x) => ['id' => $x->id, 'nom' => $x->name])->values();
        }
        // Les chiffres financiers ne sont pas communiqués au profil commercial
        if ($u->peut('finances_projets')) {
            $f = ProjetController::finances($projet);
            $d['finances'] = ['devise' => $projet->devise, 'contrat' => $projet->montant, 'budget' => $f['budget'], 'depenses' => $f['depenses'],
                'facture' => $f['facture'], 'encaisse' => $f['encaisse'], 'marge' => $f['marge'], 'alerte' => $f['alerte'],
                'couts' => $f['couts'], 'marge_prevue' => $f['marge_prevue'], 'marge_finale' => $f['marge_finale'], 'resultat' => $f['resultat']];
        }

        return $d;
    }

    /**
     * Ajoute une tâche au projet (chef du projet, ou portée « tout » en écriture).
     * POST /api/projets/{projet}/taches
     */
    public function creerTache(Request $r, Projet $projet)
    {
        $t = ProjetController::creerTache($r, $projet);

        return response()->json(['ok' => true, 'id' => $t->id], 201);
    }

    /**
     * Change l'état d'une tâche (responsable ou qui modifie le projet).
     * POST /api/taches/{tache}
     */
    public function majTache(Request $r, Tache $tache)
    {
        abort_unless($tache->saisissablePar($r->user()), 403);
        $d = $r->validate(['statut' => 'required|in:'.implode(',', Tache::STATUTS)]);
        $tache->load('precedente');
        abort_if($d['statut'] !== 'À faire' && $tache->precedente && $tache->precedente->statut !== 'Terminé', 422, "Cette tâche dépend de « {$tache->precedente?->titre} », qui n'est pas terminée.");
        $tache->update($d);

        return ['ok' => true, 'statut' => $tache->statut];
    }

    // --- Fiche d'une tâche : commentaires, temps passé, dépendance ---
    public function tache(Request $r, Tache $tache)
    {
        $tache->load(['projet.tiers', 'phase', 'responsable', 'precedente', 'commentaires.user', 'temps.user', 'photos.user']);
        $u = $r->user();
        abort_unless($tache->visiblePar($u), 403);
        $saisie = $tache->saisissablePar($u);
        $voitProjet = $tache->projet->visiblePar($u);

        return ['id' => $tache->id, 'titre' => $tache->titre, 'statut' => $tache->statut, 'priorite' => $tache->priorite, 'projet_id' => $tache->projet_id, 'projet' => $tache->projet->nom,
            'phase' => $tache->phase?->nom, 'responsable' => $tache->responsable?->name, 'debut' => $tache->debut?->toDateString(), 'echeance' => $tache->echeance?->toDateString(),
            'retard' => $tache->enRetard(), 'bloquee' => $tache->bloquee(), 'modifiable' => $saisie, 'projet_visible' => $voitProjet,
            // Lieu d'intervention : nom et adresse du client, sans ses autres données
            'lieu' => $tache->projet->tiers ? array_filter(['client' => $tache->projet->tiers->nom, 'adresse' => $tache->projet->tiers->adresse]) : null,
            'precedente' => $tache->precedente ? ['id' => $tache->precedente->id, 'titre' => $tache->precedente->titre, 'statut' => $tache->precedente->statut,
                'ouvrable' => $tache->precedente->visiblePar($u)] : null,
            'photos' => $tache->photos->map(fn ($p) => ['id' => $p->id, 'nom' => $p->nom, 'auteur' => $p->user?->name, 'le' => $p->created_at->format('d/m/Y H:i'),
                'image' => "/documents/{$p->id}?voir=1"])->values(),
            'commentaires' => $tache->commentaires->map(fn ($c) => ['id' => $c->id, 'auteur' => $c->user->name, 'date' => $c->created_at->format('d/m/Y H:i'), 'texte' => $c->texte])->values(),
            'temps' => $tache->temps->take(30)->map(fn ($x) => ['id' => $x->id, 'auteur' => $x->user->name, 'date' => $x->date->toDateString(), 'heures' => $x->heures, 'note' => $x->note])->values(),
            'heures_total' => round((float) $tache->temps->sum('heures'), 2)];
    }

    /**
     * Commente une tâche.
     * POST /api/taches/{tache}/commentaires
     */
    public function commenterTache(Request $r, Tache $tache)
    {
        $tache->load(['projet.tiers', 'commentaires']);
        abort_unless($tache->visiblePar($r->user()), 403);
        TacheController::ajouterCommentaire($r, $tache);

        return response()->json(['ok' => true], 201);
    }

    /**
     * Saisit du temps passé sur une tâche.
     * POST /api/taches/{tache}/temps
     */
    public function tempsTache(Request $r, Tache $tache)
    {
        TacheController::ajouterTemps($r, $tache);

        return response()->json(['ok' => true], 201);
    }

    /**
     * Ajoute une photo d'intervention à une tâche.
     * POST /api/taches/{tache}/photos
     */
    public function photoTache(Request $r, Tache $tache)
    {
        $p = TacheController::ajouterPhoto($r, $tache);

        return response()->json(['ok' => true, 'id' => $p->id, 'message' => 'Photo ajoutée.'], 201);
    }

    /**
     * « Mes tâches » groupées par urgence.
     * GET /api/mes-taches
     */
    public function mesTaches(Request $r)
    {
        $d = TacheController::mesTachesDonnees($r->user(), (string) $r->query('vue', 'ouvertes'));

        return ['vue' => $d['vue'], 'nb_ouvertes' => $d['nb_ouvertes'], 'groupes' => collect($d['groupes'])->map(fn ($ts, $titre) => ['titre' => $titre, 'reste' => $d['reste'][$titre] ?? 0,
            'taches' => $ts->map(fn ($t) => ['id' => $t->id, 'titre' => $t->titre, 'statut' => $t->statut, 'priorite' => $t->priorite, 'projet' => $t->projet->nom,
                'lieu' => $t->projet->tiers?->nom, 'echeance' => $t->echeance?->toDateString(), 'retard' => $t->enRetard(), 'bloquee' => $t->bloquee(),
                'photos' => $t->photos_count])->values()])->values()];
    }

    /** Transforme un lien web en écran mobile ; null si l'écran n'existe que sur le web. */
    private static function cible(string $lien): ?array
    {
        return preg_match('#^/(taches|projets|prospects)/(\d+)$#', $lien, $m)
            ? ['nom' => ['taches' => 'tache', 'projets' => 'projet', 'prospects' => 'prospect'][$m[1]], 'id' => (int) $m[2]] : null;
    }

    /**
     * Échéances du mois (ses échéances, ou celles de l'équipe avec le droit calendrier_equipe).
     * GET /api/calendrier
     */
    public function calendrier(Request $r)
    {
        $mois = preg_match('/^\d{4}-\d{2}$/', (string) $r->query('mois')) ? Carbon::parse($r->query('mois').'-01') : today()->startOfMonth();
        $ev = PlanningController::evenements($r->user(), $mois->copy(), $mois->copy()->endOfMonth(), $r->boolean('miennes'));

        return ['mois' => $mois->format('Y-m'), 'libelle' => ucfirst($mois->translatedFormat('F Y')),
            'evenements' => $ev->sortBy('jour')->values()->map(fn ($e) => ['jour' => $e['jour'], 'type' => $e['type'], 'texte' => $e['texte'], 'ton' => $e['ton'], 'cible' => self::cible($e['lien'])])];
    }

    /**
     * Recherche globale, limitée aux droits de l'utilisateur.
     * GET /api/recherche
     */
    public function recherche(Request $r)
    {
        $groupes = RechercheController::chercher($r->user(), trim((string) $r->query('q')));

        return collect($groupes)->map(fn ($lignes, $titre) => ['titre' => $titre,
            'resultats' => $lignes->map(fn ($l) => ['titre' => $l['titre'], 'detail' => $l['detail'], 'cible' => self::cible($l['lien'])])->values()])->values();
    }

    /**
     * Charge de travail par personne.
     * GET /api/charge
     */
    public function charge(Request $r)
    {
        abort_unless($r->user()->peut('charge'), 403);
        $d = PlanningController::chargeDonnees();
        $tache = fn ($t) => ['id' => $t->id, 'titre' => $t->titre, 'projet' => $t->projet->nom];

        return ['semaines' => $d['semaines']->map(fn ($s, $i) => $i === 0 ? 'Cette semaine' : 'Semaine du '.$s[0]->format('d/m'))->all(),
            'personnes' => $d['lignes']->map(fn ($l) => ['id' => $l['user']->id, 'nom' => $l['user']->name, 'role' => $l['user']->libelleRole(), 'ouvertes' => $l['ouvertes'],
                'sans_date' => $l['sansDate'], 'heures_semaine' => $l['heures'], 'heures_mois' => $l['heuresMois'], 'retard' => $l['retard']->map($tache)->values(),
                'semaines' => collect($l['semaines'])->map(fn ($ts) => $ts->map($tache)->values())->all()])->values()];
    }
}
