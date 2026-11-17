<?php

namespace App\Http\Controllers;

use App\Models\Facture;
use App\Models\Jalon;
use App\Models\Projet;
use App\Models\Relance;
use App\Models\Tache;
use App\Models\Temps;
use App\Models\Tiers;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** Vues de planification : diagramme de Gantt, calendrier et charge par personne. */
class PlanningController extends Controller
{
    /**
     * Diagramme de Gantt d'un projet (tâches, dépendances, jalons).
     * GET /projets/{projet}/gantt
     */
    public function gantt(Request $r, Projet $projet)
    {
        $projet->load(['tiers', 'phases', 'taches.responsable', 'taches.precedente', 'jalons']);
        abort_unless($projet->visiblePar($r->user()), 403);

        // Une tâche sans date de début est dessinée sur 3 jours avant son échéance
        $lignes = $projet->taches->filter(fn ($t) => $t->echeance || $t->debut)->map(function ($t) {
            $fin = $t->echeance ?? $t->debut->copy()->addDays(2);
            $debut = $t->debut ?? $fin->copy()->subDays(2);

            return (object) ['t' => $t, 'debut' => $debut, 'fin' => $fin->lt($debut) ? $debut : $fin];
        })->sortBy(fn ($l) => [$l->t->phase_id ?? PHP_INT_MAX, $l->debut->timestamp])->values();

        $bornes = $lignes->flatMap(fn ($l) => [$l->debut, $l->fin])->merge($projet->jalons->pluck('echeance')->filter())->merge(array_filter([$projet->debut, $projet->fin]));
        $min = ($bornes->min() ?? today())->copy()->startOfWeek();
        $max = ($bornes->max() ?? today()->addDays(14))->copy()->endOfWeek();

        return view('projets.gantt', ['p' => $projet, 'lignes' => $lignes, 'min' => $min, 'jours' => (int) $min->diffInDays($max) + 1,
            'sansDate' => $projet->taches->filter(fn ($t) => ! $t->echeance && ! $t->debut)]);
    }

    /**
     * Calendrier du mois : ses échéances, ou celles de l'équipe avec le droit calendrier_equipe.
     * GET /calendrier
     */
    public function calendrier(Request $r)
    {
        $u = $r->user();
        $mois = preg_match('/^\d{4}-\d{2}$/', (string) $r->query('mois')) ? Carbon::parse($r->query('mois').'-01') : today()->startOfMonth();
        $du = $mois->copy()->startOfWeek();
        $au = $mois->copy()->endOfMonth()->endOfWeek();
        $equipe = $u->peut('calendrier_equipe');
        $miennes = $r->boolean('miennes') || ! $equipe;
        $ev = self::evenements($u, $du, $au, $miennes);

        $semaines = [];
        for ($j = $du->copy(); $j->lte($au); $j->addDay()) {
            $semaines[intdiv((int) $du->diffInDays($j), 7)][] = $j->copy();
        }

        return view('projets.calendrier', ['mois' => $mois, 'semaines' => $semaines, 'ev' => $ev->groupBy('jour'), 'miennes' => $miennes, 'equipe' => $equipe]);
    }

    /** Échéances visibles par l'utilisateur entre deux dates (utilisé par le web et le mobile). */
    public static function evenements(User $u, Carbon $du, Carbon $au, bool $miennes)
    {
        // Sans le droit « calendrier de l'équipe », chacun ne voit que ses propres échéances
        $miennes = $miennes || ! $u->peut('calendrier_equipe');
        $ev = collect();
        $ajouter = fn ($date, $type, $texte, $lien, $ton = '') => $ev->push(['jour' => $date->toDateString(), 'type' => $type, 'texte' => $texte, 'lien' => $lien, 'ton' => $ton]);

        $projets = Projet::with('tiers')->whereNotIn('statut', ['Annulé'])->get()->filter->visiblePar($u)->keyBy('id');
        $dirige = $projets->where('chef_id', $u->id)->keys();
        // Ses propres tâches apparaissent toujours, même sans accès au projet (technicien)
        Tache::with('projet')->whereBetween('echeance', [$du, $au])
            ->where(fn ($w) => $w->where('responsable_id', $u->id)->orWhereIn('projet_id', $miennes ? $dirige : $projets->keys()))
            ->whereHas('projet', fn ($q) => $q->where('statut', '!=', 'Annulé'))->get()
            ->each(fn ($t) => $ajouter($t->echeance, 'Tâche', $t->titre, "/taches/{$t->id}", $t->statut === 'Terminé' ? 'ok' : ($t->enRetard() ? 'danger' : 'marque')));
        Jalon::whereIn('projet_id', $miennes ? $dirige : $projets->keys())->whereBetween('echeance', [$du, $au])->get()
            ->each(fn ($j) => $ajouter($j->echeance, 'Jalon', $j->nom.' — '.$projets[$j->projet_id]->nom, "/projets/{$j->projet_id}", $j->atteint ? 'ok' : 'alerte'));
        if ($u->peut('prospects')) {
            Relance::with('tiers')->where('fait', false)->whereBetween('echeance', [$du, $au])->whereIn('tiers_id', Tiers::visibles($u)->select('id'))
                ->when($miennes, fn ($q) => $q->where('user_id', $u->id))->get()
                ->each(fn ($x) => $ajouter($x->echeance, 'Relance', $x->tiers->nom.' : '.$x->libelle, "/prospects/{$x->tiers_id}", $x->enRetard() ? 'danger' : ''));
        }
        // Les échéances de factures sont le travail de ceux qui encaissent
        if ($u->peut('tresorerie', $miennes ? 'w' : 'r')) {
            Facture::with('tiers')->where('annulee', false)->whereBetween('echeance', [$du, $au])->get()->filter(fn ($f) => $f->reste() > 0.005)
                ->each(fn ($f) => $ajouter($f->echeance, 'Facture', "{$f->numero} — {$f->tiers->nom}", "/factures/{$f->id}", $f->enRetard() ? 'danger' : 'alerte'));
        }

        return $ev;
    }

    /** Charge par personne : tâches ouvertes par semaine sur 4 semaines, retards et heures saisies. */
    public function charge(Request $r)
    {
        abort_unless($r->user()->peut('charge'), 403);

        return view('projets.charge', self::chargeDonnees());
    }

    /** Charge de travail des 4 prochaines semaines par personne (partagé avec l'API). */
    public static function chargeDonnees(): array
    {
        $lundi = today()->startOfWeek();
        $semaines = collect(range(0, 3))->map(fn ($i) => [$lundi->copy()->addWeeks($i), $lundi->copy()->addWeeks($i)->endOfWeek()]);
        $taches = Tache::with('projet')->where('statut', '!=', 'Terminé')->whereNotNull('responsable_id')
            ->whereHas('projet', fn ($q) => $q->whereNotIn('statut', ['Terminé', 'Annulé']))->get()->groupBy('responsable_id');
        $heures = Temps::where('date', '>=', $lundi)->selectRaw('user_id, SUM(heures) h')->groupBy('user_id')->pluck('h', 'user_id');
        $heuresMois = Temps::where('date', '>=', today()->startOfMonth())->selectRaw('user_id, SUM(heures) h')->groupBy('user_id')->pluck('h', 'user_id');

        $lignes = User::where('actif', true)->orderBy('name')->get()->map(function ($u) use ($taches, $semaines, $heures, $heuresMois) {
            $t = $taches[$u->id] ?? collect();

            return ['user' => $u, 'ouvertes' => $t->count(), 'retard' => $t->filter->enRetard(), 'sansDate' => $t->whereNull('echeance')->count(),
                'semaines' => $semaines->map(fn ($s) => $t->filter(fn ($x) => $x->echeance && $x->echeance->between($s[0], $s[1])))->all(),
                'heures' => (float) ($heures[$u->id] ?? 0), 'heuresMois' => (float) ($heuresMois[$u->id] ?? 0)];
        })->filter(fn ($l) => $l['ouvertes'] || $l['heuresMois'] || in_array($l['user']->role, ['chef_projet', 'technicien'], true))->values();

        return ['lignes' => $lignes, 'semaines' => $semaines];
    }
}
