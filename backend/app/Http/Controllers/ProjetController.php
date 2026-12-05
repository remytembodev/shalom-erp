<?php

namespace App\Http\Controllers;

use App\Mail\MessageErp;
use App\Models\Budget;
use App\Models\Document;
use App\Models\Jalon;
use App\Models\Modele;
use App\Models\Phase;
use App\Models\Projet;
use App\Models\Tache;
use App\Models\Tiers;
use App\Models\User;
use App\Support\Erp;
use App\Support\Notifier;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Projets : liste, fiche, tâches, phases, jalons, budget, documents et modèles. */
class ProjetController extends Controller
{
    /**
     * Liste des projets visibles par l'utilisateur, filtrable, 30 par page.
     * GET /projets
     */
    public function index(Request $r)
    {
        $projets = Projet::with(['tiers', 'chef', 'taches', 'budgets'])
            ->when($r->filled('statut'), fn ($q) => $q->where('statut', $r->statut))
            ->when($r->filled('q'), fn ($q) => $q->where('nom', 'like', '%'.$r->q.'%'))
            ->orderByDesc('id')->get()->filter->visiblePar($r->user())->values();
        $page = max(1, (int) $r->query('page', 1));
        $projets = new LengthAwarePaginator($projets->forPage($page, 30)->values(), $projets->count(), 30, $page,
            ['path' => $r->url(), 'query' => $r->query()]);

        return view('projets.index', ['projets' => $projets]);
    }

    /** Listes des formulaires : clients et utilisateurs actifs. */
    private function listes(): array
    {
        return ['clients' => Tiers::where('type', 'client')->orderBy('nom')->get(), 'utilisateurs' => User::where('actif', true)->orderBy('name')->get()];
    }

    /** Valide les champs d'un projet. */
    private function donnees(Request $r): array
    {
        $d = $r->validate([
            'nom' => 'required|string|max:190', 'tiers_id' => 'nullable|exists:tiers,id', 'description' => 'nullable|string|max:5000',
            'chef_id' => 'nullable|exists:users,id', 'debut' => 'nullable|date', 'fin' => 'nullable|date|after_or_equal:debut',
            'montant' => 'nullable', 'devise' => 'required|in:USD,CDF', 'statut' => 'required|in:'.implode(',', Projet::STATUTS),
        ]);
        $d['montant'] = Erp::nombre($d['montant'] ?? 0);
        // Un chef de projet ne peut pas s'attribuer ou transférer un projet lui-même
        if ($r->user()->perimetre('projets') !== null) {
            $d['chef_id'] = $r->user()->id;
        }

        return $d;
    }

    /**
     * Formulaire de création d'un projet (avec choix d'un modèle).
     * GET /projets/nouveau
     */
    public function create()
    {
        return view('projets.form', $this->listes() + ['p' => new Projet(['devise' => 'USD', 'statut' => 'En préparation']), 'modeles' => Modele::orderBy('nom')->get()]);
    }

    /**
     * Crée un projet, éventuellement à partir d'un modèle (phases, tâches, budgets, jalons).
     * POST /projets
     */
    public function store(Request $r)
    {
        $r->validate(['modele_id' => 'nullable|exists:modeles,id']);
        $p = \DB::transaction(function () use ($r) {
            $p = Projet::create($this->donnees($r));
            if ($r->filled('modele_id')) {
                self::appliquerModele($p, Modele::find($r->modele_id));
            }

            return $p;
        });
        Erp::journal('Création de projet', 'projet', $p->id, $p->nom);

        return redirect("/projets/{$p->id}")->with('ok', $r->filled('modele_id') ? 'Projet créé à partir du modèle : phases, tâches, budget et jalons sont en place.' : 'Projet créé.');
    }

    /** Enregistre la structure du projet comme modèle : les dates deviennent des décalages en jours depuis le début. */
    public function enregistrerModele(Request $r, Projet $projet)
    {
        Gate::authorize('update', $projet);
        $d = $r->validate(['nom' => 'required|string|max:120']);
        $projet->load(['phases', 'taches', 'budgets', 'jalons']);
        $origine = $projet->debut ?? $projet->taches->map(fn ($t) => $t->debut ?? $t->echeance)->filter()->min() ?? today();
        $jour = fn ($date) => $date ? (int) $origine->diffInDays($date, false) : null;
        $index = $projet->taches->pluck('id')->flip();
        Modele::create(['nom' => $d['nom'], 'contenu' => [
            'phases' => $projet->phases->pluck('nom')->all(),
            'taches' => $projet->taches->map(fn ($t) => ['titre' => $t->titre, 'phase' => $projet->phases->firstWhere('id', $t->phase_id)?->nom, 'priorite' => $t->priorite,
                'debut' => $jour($t->debut), 'echeance' => $jour($t->echeance), 'depend' => $t->depend_de ? ($index[$t->depend_de] ?? null) : null])->values()->all(),
            'budgets' => $projet->budgets->map(fn ($b) => ['poste' => $b->poste, 'montant' => $b->montant])->all(),
            'jalons' => $projet->jalons->map(fn ($j) => ['nom' => $j->nom, 'jour' => $jour($j->echeance), 'pct' => $projet->montant > 0 ? round(100 * $j->montant / $projet->montant, 2) : 0])->all(),
            'devise' => $projet->devise,
        ]]);
        Erp::journal('Création de modèle de projet', 'projet', $projet->id, $d['nom']);

        return back()->with('ok', "Modèle « {$d['nom']} » enregistré. Il est proposé à la création d'un projet.");
    }

    /**
     * Supprime un modèle de projet.
     * POST /modeles/{modele}/supprimer
     */
    public function supprimerModele(Modele $modele)
    {
        $modele->delete(); // mise de côté : l'administrateur peut le rétablir
        Erp::journal('Suppression de modèle', 'modele', $modele->id, $modele->nom);

        return back()->with('ok', 'Modèle supprimé (rétablissable).');
    }

    /** Recopie le contenu d'un modèle dans un projet en recalculant les dates. */
    public static function appliquerModele(Projet $p, Modele $m): void
    {
        $c = $m->contenu;
        $origine = $p->debut ?? today();
        $date = fn ($j) => $j === null ? null : $origine->copy()->addDays((int) $j);
        $phases = [];
        foreach ($c['phases'] ?? [] as $nom) {
            $phases[$nom] = $p->phases()->create(['nom' => $nom])->id;
        }
        $ids = [];
        foreach ($c['taches'] ?? [] as $i => $t) {
            $ids[$i] = $p->taches()->create(['titre' => $t['titre'], 'phase_id' => $phases[$t['phase'] ?? ''] ?? null, 'priorite' => $t['priorite'] ?? 'Normale',
                'debut' => $date($t['debut'] ?? null), 'echeance' => $date($t['echeance'] ?? null)])->id;
        }
        foreach ($c['taches'] ?? [] as $i => $t) {
            if (isset($t['depend'], $ids[$t['depend']])) {
                Tache::whereKey($ids[$i])->update(['depend_de' => $ids[$t['depend']]]);
            }
        }
        // Les budgets du modèle sont convertis dans la devise du nouveau projet
        foreach ($c['budgets'] ?? [] as $b) {
            Budget::create(['projet_id' => $p->id, 'poste' => $b['poste'], 'montant' => Erp::convertir($b['montant'], $c['devise'] ?? $p->devise, $p->devise)]);
        }
        foreach ($c['jalons'] ?? [] as $j) {
            $p->jalons()->create(['nom' => $j['nom'], 'echeance' => $date($j['jour'] ?? null), 'montant' => round($p->montant * ($j['pct'] ?? 0) / 100, 2)]);
        }
    }

    /** Charge un projet et ses relations après contrôle de visibilité. */
    private function charger(Request $r, Projet $projet): Projet
    {
        $projet->load(['tiers', 'chef', 'phases', 'taches.responsable', 'taches.phase', 'jalons.facture', 'budgets', 'documents.user', 'factures']);
        Gate::authorize('view', $projet);

        return $projet;
    }

    /**
     * Budget, dépenses réelles et rentabilité du projet.
     * - marge prévue : contrat − budget (ce qu'on comptait gagner) ;
     * - marge estimée à la fin : contrat − coûts, en retenant le plus élevé du budget ou des coûts déjà engagés
     *   (elle ne baisse que si les coûts dépassent le budget : c'est le vrai signal d'alerte) ;
     * - résultat à date : facturé − coûts engagés (décaissés + factures fournisseur à payer), normalement
     *   négatif en début de projet, à lire avec l'avancement.
     */
    public static function finances(Projet $p): array
    {
        $postes = collect(Projet::POSTES)->map(fn ($poste) => ['poste' => $poste, 'budget' => round((float) $p->budgets->where('poste', $poste)->sum('montant'), 2), 'reel' => $p->depenses($poste)]);
        $depenses = $p->depenses();
        $autres = round($depenses - $postes->sum('reel'), 2);
        if (abs($autres) > 0.005) {
            $postes->push(['poste' => 'Non affecté à un poste', 'budget' => 0, 'reel' => $autres]);
        }
        $facture = $p->facture();
        $budget = $p->budgetTotal();
        $aPayer = $p->aPayer();
        $couts = round($depenses + $aPayer, 2);
        $contrat = (float) $p->montant;

        return ['postes' => $postes, 'budget' => $budget, 'depenses' => $depenses, 'a_payer' => $aPayer, 'couts' => $couts,
            'facture' => $facture, 'encaisse' => $p->encaisse(),
            'marge_prevue' => $budget > 0 ? round($contrat - $budget, 2) : null,
            'marge_finale' => round($contrat - max($budget, $couts), 2),
            'resultat' => round($facture - $couts, 2),
            'marge' => round($facture - $couts, 2), // ancien nom, gardé pour les applications mobiles pas encore mises à jour
            'alerte' => $p->alerteBudget()];
    }

    /**
     * Fiche projet : tâches, documents, jalons, budget et finances selon les droits.
     * GET /projets/{projet}
     */
    public function show(Request $r, Projet $projet)
    {
        $p = $this->charger($r, $projet);

        return view('projets.show', $this->listes() + ['p' => $p, 'fin' => self::finances($p), 'modifiable' => $p->modifiablePar($r->user())]);
    }

    /**
     * Tableau des tâches par état.
     * GET /projets/{projet}/kanban
     */
    public function kanban(Request $r, Projet $projet)
    {
        $p = $this->charger($r, $projet);

        return view('projets.kanban', ['p' => $p, 'modifiable' => $p->modifiablePar($r->user())]);
    }

    /**
     * Rapport d'avancement (version écran).
     * GET /projets/{projet}/rapport
     */
    public function rapport(Request $r, Projet $projet)
    {
        $p = $this->charger($r, $projet);

        return view('projets.rapport', ['p' => $p, 'fin' => self::finances($p), 'interne' => $r->user()->peut('finances_projets')]);
    }

    /**
     * Modifie les informations du projet.
     * POST /projets/{projet}
     */
    public function update(Request $r, Projet $projet)
    {
        Gate::authorize('update', $projet);
        $projet->update($this->donnees($r));
        Erp::journal('Modification de projet', 'projet', $projet->id, $projet->nom.' — '.$projet->statut);

        return back()->with('ok', 'Projet mis à jour.');
    }

    /**
     * Ajoute une phase au projet.
     * POST /projets/{projet}/phases
     */
    public function phase(Request $r, Projet $projet)
    {
        Gate::authorize('update', $projet);
        $projet->phases()->create($r->validate(['nom' => 'required|string|max:120']));

        return back()->with('ok', 'Phase ajoutée.');
    }

    /**
     * Renomme une phase.
     * POST /phases/{phase}
     */
    public function modifierPhase(Request $r, Phase $phase)
    {
        Gate::authorize('update', $phase->projet);
        $phase->update($r->validate(['nom' => 'required|string|max:120']));

        return back()->with('ok', 'Phase renommée.');
    }

    /**
     * Supprime une phase ; ses tâches sont conservées, sans phase.
     * POST /phases/{phase}/supprimer
     */
    public function supprimerPhase(Request $r, Phase $phase)
    {
        Gate::authorize('update', $phase->projet);
        \DB::transaction(function () use ($phase) {
            // Les tâches sont gardées (sans phase) ; leur liste est conservée pour un rétablissement
            $phase->update(['taches_detachees' => Tache::where('phase_id', $phase->id)->pluck('id')->all()]);
            Tache::where('phase_id', $phase->id)->update(['phase_id' => null]);
            $phase->delete();
        });
        Erp::journal('Suppression de phase', 'projet', $phase->projet_id, $phase->nom);

        return back()->with('ok', "Phase « {$phase->nom} » supprimée ; ses tâches sont conservées. Elle reste rétablissable.");
    }

    /**
     * Ajoute une tâche au projet.
     * POST /projets/{projet}/taches
     */
    public function tache(Request $r, Projet $projet)
    {
        self::creerTache($r, $projet);

        return back()->with('ok', 'Tâche ajoutée.');
    }

    /**
     * Crée une tâche dans le projet (partagé avec l'API mobile) : réservé à qui peut modifier le projet
     * (chef du projet, ou portée « tout »). La phase doit appartenir au projet, le responsable être un compte actif ;
     * il est prévenu s'il n'a pas créé la tâche lui-même.
     */
    public static function creerTache(Request $r, Projet $projet): Tache
    {
        Gate::authorize('update', $projet);
        $d = $r->validate(['titre' => 'required|string|max:190',
            'phase_id' => ['nullable', Rule::exists('phases', 'id')->where('projet_id', $projet->id)],
            'responsable_id' => ['nullable', Rule::exists('users', 'id')->where('actif', true)],
            'debut' => 'nullable|date', 'echeance' => 'nullable|date|after_or_equal:debut', 'priorite' => 'required|in:'.implode(',', Tache::PRIORITES)]);
        $t = $projet->taches()->create($d);
        if ($t->responsable_id && $t->responsable_id !== $r->user()->id) {
            Notifier::utilisateurs(User::whereKey($t->responsable_id)->get(), new MessageErp(
                "Nouvelle tâche : {$t->titre}", "{$r->user()->name} vous a confié la tâche « {$t->titre} » du projet {$projet->nom}"
                .($t->echeance ? ', à terminer pour le '.$t->echeance->format('d/m/Y') : '').'.',
                [], Notifier::url("/taches/{$t->id}"), 'Voir la tâche'));
        }

        return $t;
    }

    /** Le chef de projet et le responsable de la tâche peuvent en changer l'état. */
    public function majTache(Request $r, Tache $tache)
    {
        Gate::authorize('saisir', $tache);
        $d = $r->validate(['statut' => 'required|in:'.implode(',', Tache::STATUTS)]);
        $tache->load('precedente');
        if ($d['statut'] !== 'À faire' && $tache->precedente && $tache->precedente->statut !== 'Terminé') {
            throw ValidationException::withMessages(['statut' => "Cette tâche dépend de « {$tache->precedente->titre} », qui n'est pas terminée."]);
        }
        $tache->update($d);

        // Depuis la fiche projet, le statut part sans recharger la page
        return $r->expectsJson() ? response()->json(['message' => 'Tâche mise à jour.', 'statut' => $tache->statut]) : back()->with('ok', 'Tâche mise à jour.');
    }

    /**
     * Ajoute un jalon de facturation.
     * POST /projets/{projet}/jalons
     */
    public function jalon(Request $r, Projet $projet)
    {
        Gate::authorize('update', $projet);
        $d = $r->validate(['nom' => 'required|string|max:190', 'echeance' => 'nullable|date', 'montant' => 'nullable']);
        $projet->jalons()->create(['nom' => $d['nom'], 'echeance' => $d['echeance'] ?? null, 'montant' => Erp::nombre($d['montant'] ?? 0)]);

        return back()->with('ok', 'Jalon ajouté.');
    }

    /**
     * Marque un jalon comme atteint (il peut alors être facturé).
     * POST /jalons/{jalon}/atteint
     */
    public function jalonAtteint(Request $r, Jalon $jalon)
    {
        Gate::authorize('update', $jalon->projet);
        $jalon->update(['atteint' => true]);
        Erp::journal('Jalon atteint', 'jalon', $jalon->id, $jalon->nom);
        Notifier::jalonAtteint($jalon);

        return back()->with('ok', $jalon->montant > 0 ? 'Jalon atteint : la facture correspondante peut maintenant être émise par le service financier.' : 'Jalon atteint.');
    }

    /**
     * Fixe le budget d'un poste (main-d'œuvre, matériel…).
     * POST /projets/{projet}/budgets
     */
    public function budget(Request $r, Projet $projet)
    {
        Gate::authorize('update', $projet);
        $d = $r->validate(['poste' => 'required|in:'.implode(',', Projet::POSTES), 'montant' => 'required']);
        Budget::updateOrCreate(['projet_id' => $projet->id, 'poste' => $d['poste']], ['montant' => Erp::nombre($d['montant'])]);

        return back()->with('ok', 'Budget mis à jour.');
    }

    /**
     * Joint un document au projet (contrat, plans, photos…).
     * POST /projets/{projet}/documents
     */
    public function document(Request $r, Projet $projet)
    {
        Gate::authorize('update', $projet);
        $r->validate(['fichier' => 'required|file|max:10240|mimes:pdf,png,jpg,jpeg,webp,doc,docx,xls,xlsx,csv,txt']);
        $f = $r->file('fichier');
        Document::create(['projet_id' => $projet->id, 'nom' => $f->getClientOriginalName(), 'fichier' => $f->store('documents'), 'user_id' => $r->user()->id]);

        return back()->with('ok', 'Document ajouté.');
    }
}
