<?php

namespace App\Http\Controllers;

use App\Support\DeuxFacteurs;
use App\Support\Erp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

/** Page « Ma sécurité » : double authentification, mot de passe, préférences de notification. */
class SecuriteController extends Controller
{
    public function index(Request $r)
    {
        $u = $r->user();
        $secret = null;
        if (! DeuxFacteurs::actif($u)) {
            // Secret provisoire gardé en session tant que l'utilisateur n'a pas confirmé un premier code
            $secret = $r->session()->get('deux_facteurs_provisoire') ?? DeuxFacteurs::nouveauSecret();
            $r->session()->put('deux_facteurs_provisoire', $secret);
        }
        $restants = $u->deux_facteurs_secours ? count(json_decode(decrypt($u->deux_facteurs_secours), true)) : 0;

        return view('securite.index', [
            'u' => $u, 'actif' => DeuxFacteurs::actif($u), 'obligatoire' => DeuxFacteurs::obligatoire($u), 'secret' => $secret,
            'qr' => $secret ? DeuxFacteurs::qrSvg(DeuxFacteurs::lienApplication($u, $secret)) : null,
            'codes' => $r->session()->get('codes_secours'), 'restants' => $restants,
        ]);
    }

    public function activer(Request $r)
    {
        $u = $r->user();
        $secret = $r->session()->get('deux_facteurs_provisoire');
        $r->validate(['code' => 'required|string']);
        if (! $secret || DeuxFacteurs::verifierCode($secret, $r->code) === null) {
            return back()->withErrors(['code' => "Code incorrect. Vérifiez l'heure du téléphone et saisissez le code affiché maintenant."]);
        }
        $u->forceFill(['deux_facteurs_secret' => encrypt($secret), 'deux_facteurs_actif_le' => now(), 'deux_facteurs_dernier_pas' => intdiv(time(), 30)])->save();
        $codes = DeuxFacteurs::nouveauxCodesSecours($u);
        $r->session()->forget('deux_facteurs_provisoire');
        $u->tokens()->delete(); // les téléphones devront se reconnecter avec un code
        Erp::journal('Activation de la double authentification', 'utilisateur', $u->id);

        return redirect('/securite')->with('ok', 'Double authentification activée.')->with('codes_secours', $codes);
    }

    public function regenererCodes(Request $r)
    {
        $r->validate(['password' => 'required|current_password']);
        abort_unless(DeuxFacteurs::actif($r->user()), 422);
        $codes = DeuxFacteurs::nouveauxCodesSecours($r->user());
        Erp::journal('Nouveaux codes de secours', 'utilisateur', $r->user()->id);

        return redirect('/securite')->with('ok', 'Nouveaux codes de secours générés : les anciens ne fonctionnent plus.')->with('codes_secours', $codes);
    }

    public function desactiver(Request $r)
    {
        $u = $r->user();
        abort_if(DeuxFacteurs::obligatoire($u), 403, 'La double authentification est obligatoire pour votre profil.');
        $r->validate(['password' => 'required|current_password']);
        DeuxFacteurs::desactiver($u);
        Erp::journal('Désactivation de la double authentification', 'utilisateur', $u->id);

        return redirect('/securite')->with('ok', 'Double authentification désactivée.');
    }

    public function motDePasse(Request $r)
    {
        $r->validate(['actuel' => 'required|current_password', 'password' => ['required', 'confirmed', Password::min(8)]], ['actuel.current_password' => 'Le mot de passe actuel est incorrect.']);
        $u = $r->user();
        $u->update(['password' => $r->password]);
        $u->tokens()->delete();
        \DB::table('sessions')->where('user_id', $u->id)->where('id', '!=', $r->session()->getId())->delete();
        Erp::journal('Changement de mot de passe', 'utilisateur', $u->id);

        return back()->with('ok', 'Mot de passe modifié. Vos autres appareils devront se reconnecter.');
    }

    public function notifications(Request $r)
    {
        $r->validate(['telephone' => 'nullable|string|max:30']);
        $numero = \App\Support\WhatsApp::numero($r->input('telephone'));
        if ($r->filled('telephone') && ! $numero) {
            return back()->withInput()->withErrors(['telephone' => 'Numéro invalide. Saisissez-le au format international, par exemple +243 81 000 0000.']);
        }
        if ($r->boolean('notifications_whatsapp') && ! $numero) {
            return back()->withInput()->withErrors(['telephone' => 'Indiquez votre numéro WhatsApp pour recevoir les notifications.']);
        }
        $r->user()->update(['notifications_email' => $r->boolean('notifications_email'), 'notifications_whatsapp' => $r->boolean('notifications_whatsapp'), 'telephone' => $numero]);

        return back()->with('ok', 'Préférences enregistrées.');
    }

    public function testWhatsApp(Request $r)
    {
        $u = $r->user();
        if (! $u->telephone) {
            return back()->withErrors(['telephone' => "Enregistrez d'abord votre numéro WhatsApp."]);
        }
        if (! \App\Support\WhatsApp::envoyer($u->telephone, 'Message de test', "Si vous lisez ce message, les notifications WhatsApp d'Ekenge Pilote fonctionnent.")) {
            return back()->withErrors(['telephone' => "L'envoi a échoué. Vérifiez les réglages WHATSAPP_ du fichier .env (voir le README) et le journal storage/logs/laravel.log."]);
        }

        return back()->with('ok', \App\Support\WhatsApp::mode() === 'meta' ? "Message de test envoyé au +{$u->telephone}."
            : "Message généré, mais WhatsApp est en mode « log » : il est écrit dans storage/logs/laravel.log au lieu d'être envoyé. Voir le README pour brancher le compte WhatsApp.");
    }
}
