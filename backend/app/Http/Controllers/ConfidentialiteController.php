<?php

namespace App\Http\Controllers;

use App\Support\Confidentialite;
use Illuminate\Http\Request;

/** Politique de confidentialité : lecture publique, acceptation obligatoire (web et mobile). */
class ConfidentialiteController extends Controller
{
    /**
     * Texte de la politique, lisible sans être connecté (lien depuis les pages de connexion).
     * GET /confidentialite
     */
    public function voir()
    {
        return view('confidentialite', ['sections' => Confidentialite::sections(), 'accepter' => false]);
    }

    /**
     * Page d'acceptation, affichée tant que la version en vigueur n'est pas acceptée.
     * GET /confidentialite/accepter
     */
    public function formulaire(Request $r)
    {
        if (Confidentialite::acceptee($r->user())) {
            return redirect('/');
        }

        return view('confidentialite', ['sections' => Confidentialite::sections(), 'accepter' => true]);
    }

    /**
     * Enregistre l'acceptation (case cochée obligatoire), puis ouvre l'application.
     * POST /confidentialite/accepter
     */
    public function accepter(Request $r)
    {
        $r->validate(['lu' => 'accepted'], ['lu.accepted' => 'Cochez la case pour confirmer votre engagement.']);
        Confidentialite::accepter($r->user(), 'web');

        return redirect()->intended('/');
    }

    /**
     * Texte pour l'application mobile.
     * GET /api/confidentialite
     */
    public function texte()
    {
        return ['version' => Confidentialite::VERSION, 'date' => Confidentialite::DATE, 'engagement' => Confidentialite::ENGAGEMENT,
            'sections' => collect(Confidentialite::sections())->map(fn ($s) => ['titre' => $s[0], 'paragraphes' => $s[1]])->all()];
    }

    /**
     * Acceptation depuis l'application mobile.
     * POST /api/confidentialite/accepter
     */
    public function accepterApi(Request $r)
    {
        $r->validate(['version' => 'required|in:'.Confidentialite::VERSION], ['version.in' => 'La politique a changé : relisez-la avant de l\'accepter.']);
        Confidentialite::accepter($r->user(), 'mobile');

        return ['ok' => true];
    }
}
