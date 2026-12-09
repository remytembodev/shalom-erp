<?php

namespace App\Http\Controllers;

use App\Http\Middleware\DeconnexionInactivite;
use App\Models\CompteClient;
use App\Models\User;
use App\Support\Connexion;
use App\Support\DeuxFacteurs;
use App\Support\Erp;
use Database\Seeders\ReferenceSeeder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;

/** Connexion web : installation initiale, identifiant et mot de passe, double authentification, déconnexion. */
class AuthController extends Controller
{
    /** Premier lancement : création du compte administrateur. */
    public function installation()
    {
        abort_if(User::exists(), 404);

        return view('auth.installation');
    }

    /**
     * Premier lancement : crée le compte administrateur (refusé dès qu'un utilisateur existe).
     * POST /installation
     */
    public function installer(Request $r)
    {
        abort_if(User::exists(), 404);
        $d = $r->validate([
            'name' => 'required|string|max:120', 'email' => 'required|email|max:190',
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);
        $u = User::create(['name' => $d['name'], 'email' => mb_strtolower($d['email']), 'password' => $d['password'], 'role' => 'admin']);
        ReferenceSeeder::semer();
        Auth::login($u);
        $r->session()->regenerate();
        Erp::journal('Installation : création du compte administrateur', 'utilisateur', $u->id);

        return redirect('/')->with('ok', 'Bienvenue. Créez maintenant vos comptes de trésorerie et vos utilisateurs dans Administration.');
    }

    /**
     * Page de connexion, ou l'installation si aucun compte n'existe encore.
     * GET /connexion
     */
    public function formulaire()
    {
        return User::exists() ? view('auth.connexion') : redirect('/installation');
    }

    /**
     * Vérifie l'identifiant et le mot de passe (App\Support\Connexion) ; demande le code 2FA si elle est active.
     * POST /connexion
     */
    public function connecter(Request $r)
    {
        [$u, $erreur] = Connexion::tenter($r->input('email'), $r->input('password'), clients: true);
        if (! $u) {
            return back()->withErrors(['email' => $erreur])->onlyInput('email');
        }
        // Un client qui se connecte ici est envoyé vers son espace (session séparée de celle du personnel)
        if ($u instanceof CompteClient) {
            Auth::guard('client')->login($u);
            $r->session()->regenerate();
            Erp::journal('Connexion (espace client)', 'compte_client', $u->id);

            return redirect('/espace-client');
        }
        if (DeuxFacteurs::actif($u)) {
            // Mot de passe correct : on demande maintenant le code, sans ouvrir la session
            $r->session()->regenerate();
            $r->session()->put('connexion_2fa', ['id' => $u->id, 'jusqua' => now()->addMinutes(5)->timestamp]);

            return redirect('/connexion/code');
        }
        Auth::login($u);
        $r->session()->regenerate();
        Erp::journal('Connexion', 'utilisateur', $u->id);

        return redirect()->intended('/');
    }

    /**
     * Deuxième étape : saisie du code de double authentification (délai limité).
     * GET /connexion/code
     */
    public function formulaireCode(Request $r)
    {
        $attente = $r->session()->get('connexion_2fa');
        if (! $attente || $attente['jusqua'] < now()->timestamp) {
            return redirect('/connexion')->withErrors(['email' => 'Délai dépassé. Reconnectez-vous.']);
        }

        return view('auth.code');
    }

    /**
     * Vérifie le code 2FA ou un code de secours, puis ouvre la session.
     * POST /connexion/code
     */
    public function verifierCode(Request $r)
    {
        $attente = $r->session()->get('connexion_2fa');
        if (! $attente || $attente['jusqua'] < now()->timestamp) {
            $r->session()->forget('connexion_2fa');

            return redirect('/connexion')->withErrors(['email' => 'Délai dépassé. Reconnectez-vous.']);
        }
        $u = User::find($attente['id']);
        if (! $u || ! $u->actif || ($u->verrou_jusqua && $u->verrou_jusqua->isFuture())) {
            $r->session()->forget('connexion_2fa');

            return redirect('/connexion')->withErrors(['email' => 'Connexion impossible. Réessayez plus tard.']);
        }
        if (! DeuxFacteurs::valider($u, $r->input('code'))) {
            if (Connexion::echecCode($u)) {
                $r->session()->forget('connexion_2fa');

                return redirect('/connexion')->withErrors(['email' => Connexion::MSG_ATTENDRE]);
            }

            return back()->withErrors(['code' => 'Code incorrect.']);
        }
        Connexion::reussite($u);
        $r->session()->forget('connexion_2fa');
        Auth::login($u);
        $r->session()->regenerate();
        Erp::journal('Connexion', 'utilisateur', $u->id);

        return redirect()->intended('/');
    }

    /**
     * Ferme la session et invalide le jeton CSRF.
     * POST /deconnexion
     */
    public function deconnecter(Request $r)
    {
        PushController::oublierNavigateur($r);
        Auth::logout();
        $r->session()->invalidate();
        $r->session()->regenerateToken();

        // Déconnexion déclenchée par le minuteur d'inactivité du navigateur
        return $r->boolean('inactif')
            ? redirect('/connexion')->withErrors(['email' => 'Vous avez été déconnecté après '.DeconnexionInactivite::minutes().' minutes d’inactivité. Reconnectez-vous pour continuer.'])
            : redirect('/connexion');
    }
}
