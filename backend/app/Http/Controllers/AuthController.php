<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Connexion;
use App\Support\DeuxFacteurs;
use App\Support\Erp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;

class AuthController extends Controller
{
    /** Premier lancement : création du compte administrateur. */
    public function installation()
    {
        abort_if(User::exists(), 404);

        return view('auth.installation');
    }

    public function installer(Request $r)
    {
        abort_if(User::exists(), 404);
        $d = $r->validate([
            'name' => 'required|string|max:120', 'email' => 'required|email|max:190',
            'password' => ['required', 'confirmed', Password::min(8)],
        ]);
        $u = User::create(['name' => $d['name'], 'email' => mb_strtolower($d['email']), 'password' => $d['password'], 'role' => 'admin']);
        \Database\Seeders\ReferenceSeeder::semer();
        Auth::login($u);
        $r->session()->regenerate();
        Erp::journal('Installation : création du compte administrateur', 'utilisateur', $u->id);

        return redirect('/')->with('ok', 'Bienvenue. Créez maintenant vos comptes de trésorerie et vos utilisateurs dans Administration.');
    }

    public function formulaire()
    {
        return User::exists() ? view('auth.connexion') : redirect('/installation');
    }

    public function connecter(Request $r)
    {
        [$u, $erreur] = Connexion::tenter($r->input('email'), $r->input('password'));
        if (! $u) {
            return back()->withErrors(['email' => $erreur])->onlyInput('email');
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

    public function formulaireCode(Request $r)
    {
        $attente = $r->session()->get('connexion_2fa');
        if (! $attente || $attente['jusqua'] < now()->timestamp) {
            return redirect('/connexion')->withErrors(['email' => 'Délai dépassé. Reconnectez-vous.']);
        }

        return view('auth.code');
    }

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

                return redirect('/connexion')->withErrors(['email' => 'Trop de codes incorrects : compte verrouillé '.Connexion::VERROU_MINUTES.' minutes.']);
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

    public function deconnecter(Request $r)
    {
        Auth::logout();
        $r->session()->invalidate();
        $r->session()->regenerateToken();

        return redirect('/connexion');
    }
}
