<?php

namespace App\Http\Controllers;

use App\Models\Reunion;
use App\Support\Reunions;
use App\Support\Visio;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Salle de réunion en ligne (site) : liste, planification, fiche, salle audio avec partage d'écran. */
class ReunionController extends Controller
{
    /** GET /reunions : prochaines réunions et historique. */
    public function index(Request $r)
    {
        return view('reunions.index', Reunions::listes($r->user()) + ['invitables' => Reunions::invitables($r->user())]);
    }

    /** POST /reunions : planifie une réunion ; « maintenant » l'ouvre tout de suite et entre dans la salle. */
    public function store(Request $r)
    {
        $immediate = $r->boolean('maintenant');
        $d = $r->validate(Reunions::regles($immediate), Reunions::messages());
        $reunion = Reunions::creer($r->user(), $d, $immediate);

        return $immediate
            ? redirect('/reunions/'.$reunion->id.'/salle')
            : redirect('/reunions/'.$reunion->id)->with('ok', 'Réunion planifiée. Les invités ont été prévenus.');
    }

    /** GET /reunions/{reunion} : fiche de la réunion. */
    public function show(Request $r, Reunion $reunion)
    {
        abort_unless($reunion->visiblePar($r->user()), 404);

        return view('reunions.show', ['reunion' => $reunion->load(['organisateur', 'invites']), 'invitables' => Reunions::invitables($r->user())]);
    }

    /** POST /reunions/{reunion} : modification par l'organisateur. */
    public function update(Request $r, Reunion $reunion)
    {
        abort_unless($reunion->visiblePar($r->user()) && $reunion->geree($r->user()), 403);
        Reunions::modifier($r->user(), $reunion, $r->validate(Reunions::regles(), Reunions::messages()));

        return back()->with('ok', 'Réunion modifiée. Les invités ont été prévenus.');
    }

    /** POST /reunions/{reunion}/annuler */
    public function annuler(Request $r, Reunion $reunion)
    {
        abort_unless($reunion->visiblePar($r->user()) && $reunion->geree($r->user()), 403);
        Reunions::annuler($r->user(), $reunion);

        return back()->with('ok', 'Réunion annulée. Les invités ont été prévenus.');
    }

    /** POST /reunions/{reunion}/terminer : ferme la salle pour tout le monde. */
    public function terminer(Request $r, Reunion $reunion)
    {
        abort_unless($reunion->visiblePar($r->user()) && $reunion->geree($r->user()), 403);
        Reunions::terminer($r->user(), $reunion);

        return $r->expectsJson() ? ['ok' => true] : redirect('/reunions/'.$reunion->id)->with('ok', 'Réunion terminée.');
    }

    /** GET /reunions/{reunion}/salle : la salle (son, participants, écran partagé). */
    public function salle(Request $r, Reunion $reunion)
    {
        abort_unless($reunion->visiblePar($r->user()), 404);
        if (! $reunion->ouverte()) {
            return redirect('/reunions/'.$reunion->id);
        }

        return view('reunions.salle', ['reunion' => $reunion->load(['organisateur', 'invites']), 'donnees' => Reunions::json($reunion, $r->user(), true)]);
    }

    /** POST /reunions/{reunion}/jeton : laissez-passer pour entrer (JSON). */
    public function jeton(Request $r, Reunion $reunion)
    {
        abort_unless($reunion->visiblePar($r->user()), 404);

        return Reunions::entrer($r->user(), $reunion);
    }

    /** POST /reunions/{reunion}/moderer : l'organisateur coupe un micro ou fait sortir un participant (JSON). */
    public function moderer(Request $r, Reunion $reunion)
    {
        return self::moderation($r, $reunion);
    }

    /** Commun au site et à l'application. */
    public static function moderation(Request $r, Reunion $reunion): array
    {
        abort_unless($reunion->visiblePar($r->user()) && $reunion->geree($r->user()), 403);
        $d = $r->validate(['action' => 'required|in:couper,retirer', 'identite' => 'required|string|max:20', 'piste' => 'required_if:action,couper|nullable|string|max:64']);
        $id = Visio::utilisateurDe($d['identite']);
        $membre = $id && ($id === $reunion->organisateur_id || $reunion->invites()->whereKey($id)->exists());
        if (! $membre || $id === $r->user()->id) {
            throw ValidationException::withMessages(['identite' => 'Participant inconnu dans cette réunion.']);
        }
        $ok = $d['action'] === 'couper' ? Visio::couperMicro($reunion, $d['identite'], $d['piste']) : Visio::retirer($reunion, $d['identite']);
        if (! $ok) {
            throw ValidationException::withMessages(['identite' => 'Le serveur de conférence n\'a pas répondu. Réessayez.']);
        }

        return ['ok' => true];
    }
}
