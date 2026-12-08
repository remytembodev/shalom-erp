<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ActionProspection;
use App\Models\Relance;
use App\Support\Prospection;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/** Programme de prospection sur le mobile : une semaine jour par jour, et les gestes du terrain (fait, reporter, ajouter). */
class ProspectionApiController extends Controller
{
    private static function action(ActionProspection $a): array
    {
        return ['id' => $a->id, 'date' => $a->date->toDateString(), 'heure' => $a->heure, 'type' => $a->type, 'tiers_id' => $a->tiers_id,
            'cible' => $a->libelleCible(), 'objectif' => $a->objectif, 'statut' => $a->statut, 'en_retard' => $a->enRetard(),
            'reports' => $a->reports, 'compte_rendu' => $a->compte_rendu];
    }

    /**
     * La semaine demandée (du lundi au dimanche), les actions en retard et l'avancement du mois.
     * GET /api/prospection?semaine=AAAA-MM-JJ&commercial=
     */
    public function semaine(Request $r)
    {
        $u = $r->user();
        $commerciaux = Prospection::commerciaux($u);
        $commercial = (int) $r->query('commercial', $u->id);
        abort_unless($commerciaux->contains('id', $commercial), 403);
        $jour = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $r->query('semaine')) ? Carbon::parse($r->query('semaine')) : today();
        $debut = $jour->copy()->startOfWeek(Carbon::MONDAY)->startOfDay();
        $fin = $debut->copy()->addDays(6);
        $actions = Prospection::actions($commercial, $debut, $fin)->groupBy(fn ($a) => $a->date->toDateString());
        $relances = Prospection::relances($commercial, $debut, $fin)->groupBy(fn ($x) => $x->echeance->toDateString());
        $mois = today()->between($debut, $fin) ? today()->startOfMonth() : $debut->copy()->startOfMonth();

        return [
            'debut' => $debut->toDateString(), 'fin' => $fin->toDateString(),
            'titre' => 'Du '.$debut->day.' '.($debut->month !== $fin->month ? Prospection::MOIS[$debut->month - 1].' ' : '').'au '.$fin->day.' '.Prospection::MOIS[$fin->month - 1],
            'commercial' => ['id' => $commercial, 'name' => $commerciaux->firstWhere('id', $commercial)->name],
            'commerciaux' => $commerciaux->map(fn ($c) => ['id' => $c->id, 'name' => $c->name])->values(),
            'modifiable' => Prospection::peutGerer($u, $commercial),
            'jours' => collect(range(0, 6))->map(function ($i) use ($debut, $actions, $relances) {
                $j = $debut->copy()->addDays($i);
                $cle = $j->toDateString();

                return ['date' => $cle, 'libelle' => ucfirst(Prospection::libelleJour($j)), 'aujourdhui' => $j->isToday(), 'passe' => $j->lt(today()),
                    'actions' => ($actions[$cle] ?? collect())->map(fn ($a) => self::action($a))->values(),
                    'relances' => ($relances[$cle] ?? collect())->map(fn (Relance $x) => ['id' => $x->id, 'libelle' => $x->libelle, 'tiers_id' => $x->tiers_id, 'tiers' => $x->tiers?->nom])->values()];
            }),
            'retard' => Prospection::enRetard($commercial)->map(fn ($a) => self::action($a))->values(),
            'mois' => Prospection::libelleMois($mois),
            'bilan' => Prospection::bilan($commercial, $mois),
            'orientations' => Prospection::programme($commercial, $mois)->orientations,
            'types' => ActionProspection::TYPES,
            'repetitions' => collect(Prospection::REPETITIONS)->map(fn ($l, $k) => ['valeur' => $k, 'libelle' => $l])->values(),
        ];
    }

    /** POST /api/prospection/actions */
    public function ajouter(Request $r)
    {
        $d = $r->validate(Prospection::regles() + ['commercial' => 'nullable|integer', 'repeter' => ['nullable', Rule::in(array_keys(Prospection::REPETITIONS))]]);
        $faites = Prospection::planifier($r->user(), (int) ($d['commercial'] ?? $r->user()->id), $d, $d['repeter'] ?? 'non');

        return response()->json(['ajoutees' => $faites->count(), 'actions' => $faites->map(fn ($a) => self::action($a))], 201);
    }

    /** POST /api/prospection/actions/{action}/faite */
    public function faite(Request $r, ActionProspection $action)
    {
        $d = $r->validate(['compte_rendu' => 'required|string|max:5000'], ['compte_rendu.required' => 'Notez en quelques mots ce qui s\'est passé.']);

        return self::action(Prospection::terminer($action, $r->user(), $d['compte_rendu']));
    }

    /** POST /api/prospection/actions/{action}/reporter */
    public function reporter(Request $r, ActionProspection $action)
    {
        $d = $r->validate(['date' => 'required|date', 'heure' => ['nullable', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/']]);

        return self::action(Prospection::reporter($action, $r->user(), $d['date'], $d['heure'] ?? null));
    }

    /** POST /api/prospection/actions/{action}/annuler */
    public function annuler(Request $r, ActionProspection $action)
    {
        return self::action(Prospection::annuler($action, $r->user()));
    }
}
