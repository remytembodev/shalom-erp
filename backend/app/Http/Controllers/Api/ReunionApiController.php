<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Controllers\ReunionController;
use App\Models\Reunion;
use App\Support\Reunions;
use Illuminate\Http\Request;

/** Salle de réunion pour l'application : mêmes règles que le site (App\Support\Reunions). */
class ReunionApiController extends Controller
{
    /** GET /api/reunions */
    public function index(Request $r)
    {
        $u = $r->user();
        $l = Reunions::listes($u);

        return [
            'prochaines' => $l['prochaines']->map(fn ($x) => Reunions::json($x, $u))->values(),
            'passees' => $l['passees']->map(fn ($x) => Reunions::json($x, $u))->values(),
            'invitables' => Reunions::invitables($u)->map(fn ($i) => ['id' => $i->id, 'nom' => $i->name, 'role' => $i->libelleRole()])->values(),
            'durees' => Reunions::DUREES,
        ];
    }

    /** POST /api/reunions : planifier, ou ouvrir tout de suite (« maintenant »). */
    public function store(Request $r)
    {
        $immediate = $r->boolean('maintenant');
        $d = $r->validate(Reunions::regles($immediate), Reunions::messages());

        return response()->json(Reunions::json(Reunions::creer($r->user(), $d, $immediate), $r->user(), true), 201);
    }

    /** GET /api/reunions/{reunion} */
    public function show(Request $r, Reunion $reunion)
    {
        abort_unless($reunion->visiblePar($r->user()), 404);

        return Reunions::json($reunion, $r->user(), true);
    }

    /** POST /api/reunions/{reunion} : modification par l'organisateur. */
    public function update(Request $r, Reunion $reunion)
    {
        abort_unless($reunion->visiblePar($r->user()) && $reunion->geree($r->user()), 403);
        Reunions::modifier($r->user(), $reunion, $r->validate(Reunions::regles(), Reunions::messages()));

        return Reunions::json($reunion->fresh(), $r->user(), true);
    }

    /** POST /api/reunions/{reunion}/annuler */
    public function annuler(Request $r, Reunion $reunion)
    {
        abort_unless($reunion->visiblePar($r->user()) && $reunion->geree($r->user()), 403);
        Reunions::annuler($r->user(), $reunion);

        return Reunions::json($reunion->fresh(), $r->user(), true);
    }

    /** POST /api/reunions/{reunion}/terminer */
    public function terminer(Request $r, Reunion $reunion)
    {
        abort_unless($reunion->visiblePar($r->user()) && $reunion->geree($r->user()), 403);
        Reunions::terminer($r->user(), $reunion);

        return ['ok' => true];
    }

    /** POST /api/reunions/{reunion}/jeton */
    public function jeton(Request $r, Reunion $reunion)
    {
        abort_unless($reunion->visiblePar($r->user()), 404);

        return Reunions::entrer($r->user(), $reunion);
    }

    /** POST /api/reunions/{reunion}/moderer */
    public function moderer(Request $r, Reunion $reunion)
    {
        return ReunionController::moderation($r, $reunion);
    }
}
