<?php

namespace App\Http\Controllers;

use App\Mail\MessageErp;
use App\Models\Tache;
use App\Models\User;
use App\Support\Erp;
use App\Support\Notifier;
use Illuminate\Http\Request;

/** Fiche d'une tâche : planification, dépendance, commentaires et temps passé. */
class TacheController extends Controller
{
    private function charger(Request $r, Tache $tache): Tache
    {
        $tache->load(['projet.tiers', 'projet.phases', 'projet.taches', 'responsable', 'precedente', 'commentaires.user', 'temps.user', 'phase']);
        abort_unless($tache->projet->visiblePar($r->user()), 403);

        return $tache;
    }

    public function show(Request $r, Tache $tache)
    {
        $t = $this->charger($r, $tache);
        $u = $r->user();

        return view('projets.tache', ['t' => $t, 'modifiable' => $t->projet->modifiablePar($u),
            'peutSaisir' => $t->projet->modifiablePar($u) || $t->responsable_id === $u->id,
            'utilisateurs' => User::where('actif', true)->orderBy('name')->get()]);
    }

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

    public function commenter(Request $r, Tache $tache)
    {
        self::ajouterCommentaire($r, $this->charger($r, $tache));

        return back()->with('ok', 'Commentaire ajouté.');
    }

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

    public function temps(Request $r, Tache $tache)
    {
        self::ajouterTemps($r, $tache);

        return back()->with('ok', 'Temps enregistré.');
    }

    public static function ajouterTemps(Request $r, Tache $tache): void
    {
        abort_unless($tache->projet->modifiablePar($r->user()) || $tache->responsable_id === $r->user()->id, 403);
        $d = $r->validate(['date' => 'nullable|date|before_or_equal:today', 'heures' => 'required', 'note' => 'nullable|string|max:190']);
        $h = Erp::nombre($d['heures']);
        if ($h <= 0 || $h > 24) {
            throw \Illuminate\Validation\ValidationException::withMessages(['heures' => 'Le nombre d\'heures doit être compris entre 0 et 24.']);
        }
        $tache->temps()->create(['date' => $d['date'] ?? today()->toDateString(), 'heures' => $h, 'note' => $d['note'] ?? null, 'user_id' => $r->user()->id]);
    }
}
