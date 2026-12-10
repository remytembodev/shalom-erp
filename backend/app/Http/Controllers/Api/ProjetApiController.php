<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Controllers\ProjetController;
use App\Http\Controllers\TacheController;
use App\Models\Intervention;
use App\Models\Projet;
use App\Models\Tache;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Projets et tâches sur le mobile : fiche projet, création et suivi des tâches, mes tâches. */
class ProjetApiController extends Controller
{
    /**
     * Projets non annulés visibles par l'utilisateur, avec avancement et nombre de tâches en retard.
     * GET /api/projets
     */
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
        Gate::forUser($u)->authorize('view', $projet);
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
        Gate::authorize('saisir', $tache);
        $d = $r->validate(['statut' => 'required|in:'.implode(',', Tache::STATUTS)]);
        $tache->load('precedente');
        abort_if($d['statut'] !== 'À faire' && $tache->precedente && $tache->precedente->statut !== 'Terminé', 422, "Cette tâche dépend de « {$tache->precedente?->titre} », qui n'est pas terminée.");
        $tache->update($d);

        return ['ok' => true, 'statut' => $tache->statut];
    }

    /**
     * Fiche d'une tâche : commentaires, temps passé, photos et dépendance.
     * GET /api/taches/{tache}
     */
    public function tache(Request $r, Tache $tache)
    {
        $tache->load(['projet.tiers', 'phase', 'responsable', 'precedente', 'commentaires.user', 'temps.user', 'photos.user']);
        $u = $r->user();
        Gate::forUser($u)->authorize('view', $tache);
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
        Gate::authorize('view', $tache);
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
}
