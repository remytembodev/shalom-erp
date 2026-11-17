<?php

namespace App\Http\Controllers;

use App\Support\TableauDeBord;
use Illuminate\Http\Request;

/** Page d'accueil après connexion. */
class DashboardController extends Controller
{
    /** Tableau de bord : indicateurs selon les droits, relances, tâches, pipeline, projets (App\Support\TableauDeBord). */
    public function __invoke(Request $r)
    {
        return view('dashboard', TableauDeBord::pour($r->user(), (string) $r->query('periode', 'mois')));
    }
}
