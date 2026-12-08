<?php

namespace App\Http\Controllers;

use App\Models\ActionProspection;
use App\Models\Tiers;
use App\Support\Erp;
use App\Support\Prospection;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Programme de prospection d'un commercial : un mois en semaines et en jours, objectifs et suivi. */
class ProspectionController extends Controller
{
    /**
     * Le mois choisi, semaine par semaine ; la direction choisit le commercial.
     * GET /prospection
     */
    public function index(Request $r)
    {
        $u = $r->user();
        $commerciaux = Prospection::commerciaux($u);
        $commercial = (int) $r->query('commercial', $u->id);
        abort_unless($commerciaux->contains('id', $commercial) && Prospection::peutVoir($u, $commercial), 403);
        $mois = Prospection::mois($r->query('mois'));
        $debut = $mois->copy()->startOfMonth();
        $fin = $mois->copy()->endOfMonth();

        return view('prospection.index', [
            'mois' => $mois, 'commerciaux' => $commerciaux, 'commercial' => $commerciaux->firstWhere('id', $commercial),
            'semaines' => Prospection::semaines($mois),
            'actions' => Prospection::actions($commercial, $debut, $fin)->groupBy(fn ($a) => $a->date->toDateString()),
            'relances' => Prospection::relances($commercial, $debut, $fin)->groupBy(fn ($x) => $x->echeance->toDateString()),
            'retard' => Prospection::enRetard($commercial)->filter(fn ($a) => $a->date->lt($debut)),
            'programme' => Prospection::programme($commercial, $mois),
            'bilan' => Prospection::bilan($commercial, $mois),
            'modifiable' => Prospection::peutGerer($u, $commercial),
            'prospects' => Tiers::visibles($u)->whereIn('type', ['prospect', 'client'])->when($commercial !== $u->id, fn ($q) => $q->where(fn ($w) => $w->where('commercial_id', $commercial)->orWhereNull('commercial_id')))
                ->orderBy('nom')->limit(500)->get(['id', 'nom', 'type']),
        ]);
    }

    /**
     * Objectifs du mois et orientations (zones, secteurs, offres).
     * POST /prospection/objectifs
     */
    public function objectifs(Request $r)
    {
        $d = $r->validate([
            'commercial' => 'required|integer', 'mois' => ['required', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            'objectif_visites' => 'nullable|integer|min:0|max:999', 'objectif_appels' => 'nullable|integer|min:0|max:999',
            'objectif_prospects' => 'nullable|integer|min:0|max:999', 'orientations' => 'nullable|string|max:2000',
        ]);
        abort_unless(Prospection::peutGerer($r->user(), (int) $d['commercial']), 403);
        $p = Prospection::programme((int) $d['commercial'], Prospection::mois($d['mois']));
        $p->fill(['objectif_visites' => (int) ($d['objectif_visites'] ?? 0), 'objectif_appels' => (int) ($d['objectif_appels'] ?? 0),
            'objectif_prospects' => (int) ($d['objectif_prospects'] ?? 0), 'orientations' => $d['orientations'] ?? null])->save();
        Erp::journal('Objectifs de prospection', 'prospection_programme', $p->id, $p->mois);

        return back()->with('ok', 'Objectifs du mois enregistrés.');
    }

    /**
     * Ajoute une action (et ses répétitions) au programme.
     * POST /prospection/actions
     */
    public function store(Request $r)
    {
        $d = $r->validate(Prospection::regles() + ['commercial' => 'required|integer', 'repeter' => ['nullable', Rule::in(array_keys(Prospection::REPETITIONS))]]);
        $faites = Prospection::planifier($r->user(), (int) $d['commercial'], $d, $d['repeter'] ?? 'non');

        return redirect('/prospection?'.http_build_query(['commercial' => $d['commercial'], 'mois' => substr($d['date'], 0, 7)]).'#j-'.$d['date'])
            ->with('ok', $faites->count() > 1 ? pluriel($faites->count(), 'action(s) ajoutée(s)').' au programme.' : 'Action ajoutée au programme.');
    }

    /**
     * Corrige une action prévue (date, heure, type, cible, objectif) ; un changement de date compte comme un report.
     * POST /prospection/actions/{action}
     */
    public function update(Request $r, ActionProspection $action)
    {
        $d = $r->validate(Prospection::regles());
        abort_unless(Prospection::peutGerer($r->user(), $action->user_id), 403);
        Prospection::verifierCible($r->user(), $d);
        Prospection::reporter($action, $r->user(), $d['date'], $d['heure'] ?? null);
        $action->update(collect($d)->only(['type', 'tiers_id', 'cible', 'objectif', 'heure'])->all());

        return back()->with('ok', 'Action mise à jour.');
    }

    /** POST /prospection/actions/{action}/faite */
    public function faite(Request $r, ActionProspection $action)
    {
        $d = $r->validate(['compte_rendu' => 'required|string|max:5000'], ['compte_rendu.required' => 'Notez en quelques mots ce qui s\'est passé.']);
        Prospection::terminer($action, $r->user(), $d['compte_rendu']);

        return back()->with('ok', $action->tiers_id ? 'Action faite : le compte rendu est aussi noté sur la fiche.' : 'Action faite.');
    }

    /** POST /prospection/actions/{action}/annuler */
    public function annuler(Request $r, ActionProspection $action)
    {
        Prospection::annuler($action, $r->user());

        return back()->with('ok', 'Action annulée.');
    }

    /** POST /prospection/actions/{action}/rouvrir */
    public function rouvrir(Request $r, ActionProspection $action)
    {
        Prospection::rouvrir($action, $r->user());

        return back()->with('ok', 'Action remise dans le programme.');
    }
}
