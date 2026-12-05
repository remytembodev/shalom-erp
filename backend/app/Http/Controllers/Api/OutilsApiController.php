<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Controllers\PlanningController;
use App\Http\Controllers\RechercheController;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** Outils transverses du mobile : calendrier, recherche globale, charge par personne. */
class OutilsApiController extends Controller
{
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
