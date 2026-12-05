<?php

namespace App\Http\Controllers;

use App\Mail\MessageErp;
use App\Models\Document;
use App\Models\Tache;
use App\Models\User;
use App\Support\Erp;
use App\Support\Notifier;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Fiche d'une tâche : planification, dépendance, commentaires et temps passé. */
class TacheController extends Controller
{
    /** Charge une tâche et ses relations après contrôle : visible par son responsable ou par qui voit le projet. */
    private function charger(Request $r, Tache $tache): Tache
    {
        $tache->load(['projet.tiers', 'projet.phases', 'projet.taches', 'responsable', 'precedente', 'commentaires.user', 'temps.user', 'phase', 'photos.user']);
        abort_unless($tache->visiblePar($r->user()), 403);

        return $tache;
    }

    /**
     * Fiche d'une tâche : état, commentaires, temps passé, photos d'intervention, planification.
     * GET /taches/{tache}
     */
    public function show(Request $r, Tache $tache)
    {
        $t = $this->charger($r, $tache);
        $u = $r->user();

        return view('projets.tache', ['t' => $t, 'modifiable' => $t->projet->modifiablePar($u), 'peutSaisir' => $t->saisissablePar($u),
            'voitProjet' => $t->projet->visiblePar($u), 'voitPrecedente' => $t->precedente && $t->precedente->visiblePar($u),
            'utilisateurs' => User::where('actif', true)->orderBy('name')->get()]);
    }

    /**
     * Modifie la planification d'une tâche (titre, dates, responsable, dépendance) ; réservé à qui modifie le projet.
     * POST /taches/{tache}/details
     */
    public function update(Request $r, Tache $tache)
    {
        abort_unless($tache->projet->modifiablePar($r->user()), 403);
        $d = $r->validate([
            'titre' => 'required|string|max:190', 'phase_id' => 'nullable|exists:phases,id', 'responsable_id' => 'nullable|exists:users,id',
            'debut' => 'nullable|date', 'echeance' => 'nullable|date|after_or_equal:debut', 'priorite' => 'required|in:'.implode(',', Tache::PRIORITES),
            'depend_de' => 'nullable|exists:taches,id',
        ]);
        if (! empty($d['depend_de'])) {
            // La dépendance doit être dans le même projet et ne pas créer de boucle
            $vue = [$tache->id];
            for ($x = Tache::find($d['depend_de']); $x; $x = $x->depend_de ? Tache::find($x->depend_de) : null) {
                if ($x->projet_id !== $tache->projet_id || in_array($x->id, $vue)) {
                    return back()->withErrors(['depend_de' => 'Dépendance impossible : elle créerait une boucle ou sort du projet.']);
                }
                $vue[] = $x->id;
            }
        }
        $tache->update($d);

        return back()->with('ok', 'Tâche mise à jour.');
    }

    /**
     * Ajoute un commentaire.
     * POST /taches/{tache}/commentaires
     */
    public function commenter(Request $r, Tache $tache)
    {
        self::ajouterCommentaire($r, $this->charger($r, $tache));

        return back()->with('ok', 'Commentaire ajouté.');
    }

    /** Enregistre un commentaire et prévient le responsable, le chef de projet et les autres participants (partagé avec l'API). */
    public static function ajouterCommentaire(Request $r, Tache $t): void
    {
        $d = $r->validate(['texte' => 'required|string|max:3000']);
        $t->commentaires()->create($d + ['user_id' => $r->user()->id]);
        // Sont prévenus : le responsable, le chef de projet et ceux qui ont déjà commenté
        $ids = collect([$t->responsable_id, $t->projet->chef_id])->merge($t->commentaires->pluck('user_id'))->filter()->unique()->reject(fn ($id) => $id === $r->user()->id);
        Notifier::utilisateurs(User::whereIn('id', $ids)->get(), new MessageErp(
            "Nouveau commentaire : {$t->titre}", "{$r->user()->name} a commenté la tâche « {$t->titre} » du projet {$t->projet->nom} : ".mb_strimwidth($d['texte'], 0, 400, '…'),
            [], Notifier::url("/taches/{$t->id}"), 'Voir la tâche'));
    }

    /** Les tâches confiées à l'utilisateur, par urgence. */
    public function mesTaches(Request $r)
    {
        return view('projets.mes-taches', self::mesTachesDonnees($r->user(), (string) $r->query('vue', 'ouvertes')));
    }

    /** Données de « Mes tâches » groupées par urgence, 40 au plus par groupe (partagé avec l'API). */
    public static function mesTachesDonnees(User $u, string $vue): array
    {
        $vue = in_array($vue, ['ouvertes', 'terminees'], true) ? $vue : 'ouvertes';
        $taches = Tache::with(['projet.tiers', 'precedente'])->withCount('photos')->where('responsable_id', $u->id)
            ->when($vue === 'ouvertes', fn ($q) => $q->where('statut', '!=', 'Terminé')->orderByRaw('echeance is null')->orderBy('echeance'))
            ->when($vue === 'terminees', fn ($q) => $q->where('statut', 'Terminé')->orderByDesc('updated_at')->limit(50))
            ->get();
        $groupes = $vue === 'terminees' ? ['Terminées' => $taches] : [
            'En retard' => $taches->filter->enRetard(),
            "Aujourd'hui" => $taches->filter(fn ($t) => $t->echeance?->isToday()),
            'Cette semaine' => $taches->filter(fn ($t) => $t->echeance && $t->echeance->gt(today()) && $t->echeance->lte(today()->endOfWeek())),
            'Plus tard' => $taches->filter(fn ($t) => $t->echeance && $t->echeance->gt(today()->endOfWeek())),
            'Sans échéance' => $taches->filter(fn ($t) => ! $t->echeance),
        ];

        $groupes = array_filter($groupes, fn ($g) => $g->isNotEmpty());
        $reste = array_map(fn ($g) => max(0, $g->count() - 40), $groupes);
        $groupes = array_map(fn ($g) => $g->take(40)->values(), $groupes);

        return ['vue' => $vue, 'groupes' => $groupes, 'reste' => $reste,
            'nb_ouvertes' => Tache::where('responsable_id', $u->id)->where('statut', '!=', 'Terminé')->count()];
    }

    /** Photo d'intervention (avant, pendant, après les travaux). */
    public function photo(Request $r, Tache $tache)
    {
        self::ajouterPhoto($r, $tache);

        return back()->with('ok', 'Photo ajoutée.');
    }

    /** Enregistre une photo d'intervention sur la tâche et dans les documents du projet (partagé avec l'API). */
    public static function ajouterPhoto(Request $r, Tache $tache): Document
    {
        abort_unless($tache->saisissablePar($r->user()), 403);
        $r->validate(['justificatif' => 'required|file|max:10240|mimes:png,jpg,jpeg,webp,heic', 'legende' => 'nullable|string|max:190'],
            ['justificatif.required' => 'Choisissez une photo.', 'justificatif.mimes' => 'Le fichier doit être une photo.']);
        $f = $r->file('justificatif');
        $nom = trim((string) $r->input('legende')) ?: 'Photo du '.now()->format('d/m/Y H:i');

        return Document::create(['projet_id' => $tache->projet_id, 'tache_id' => $tache->id, 'nom' => mb_strimwidth($nom, 0, 190),
            'fichier' => $f->store('documents'), 'user_id' => $r->user()->id]);
    }

    /**
     * Saisit du temps passé.
     * POST /taches/{tache}/temps
     */
    public function temps(Request $r, Tache $tache)
    {
        self::ajouterTemps($r, $tache);

        return back()->with('ok', 'Temps enregistré.');
    }

    /** Enregistre du temps passé (entre 0 et 24 h) pour le responsable ou qui modifie le projet (partagé avec l'API). */
    public static function ajouterTemps(Request $r, Tache $tache): void
    {
        abort_unless($tache->saisissablePar($r->user()), 403);
        $d = $r->validate(['date' => 'nullable|date|before_or_equal:today', 'heures' => 'required', 'note' => 'nullable|string|max:190']);
        $h = Erp::nombre($d['heures'], 'heures', false);
        if ($h <= 0 || $h > 24) {
            throw ValidationException::withMessages(['heures' => 'Le nombre d\'heures doit être compris entre 0 et 24.']);
        }
        $tache->temps()->create(['date' => $d['date'] ?? today()->toDateString(), 'heures' => $h, 'note' => $d['note'] ?? null, 'user_id' => $r->user()->id]);
    }
}
