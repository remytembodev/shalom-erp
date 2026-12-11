<?php

namespace App\Http\Controllers;

use App\Support\DeuxFacteurs;
use App\Support\Erp;
use App\Support\WhatsApp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;

/** Page « Ma sécurité » : double authentification, mot de passe, préférences de notification. */
class SecuriteController extends Controller
{
    /**
     * Page « Ma sécurité » : activation de la 2FA (QR code), codes de secours, mot de passe, notifications.
     * GET /securite
     */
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

    /**
     * Active la double authentification après vérification d'un premier code.
     * POST /securite/activer
     */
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
        $u->revoquerAppareils(); // les téléphones devront se reconnecter avec un code
        Erp::journal('Activation de la double authentification', 'utilisateur', $u->id);

        return redirect('/securite')->with('ok', 'Double authentification activée.')->with('codes_secours', $codes);
    }

    /**
     * Génère de nouveaux codes de secours (mot de passe exigé).
     * POST /securite/codes
     */
    public function regenererCodes(Request $r)
    {
        $r->validate(['password' => 'required|current_password']);
        abort_unless(DeuxFacteurs::actif($r->user()), 422);
        $codes = DeuxFacteurs::nouveauxCodesSecours($r->user());
        Erp::journal('Nouveaux codes de secours', 'utilisateur', $r->user()->id);

        return redirect('/securite')->with('ok', 'Nouveaux codes de secours générés : les anciens ne fonctionnent plus.')->with('codes_secours', $codes);
    }

    /**
     * Désactive la 2FA, sauf pour les profils où elle est obligatoire.
     * POST /securite/desactiver
     */
    public function desactiver(Request $r)
    {
        $u = $r->user();
        abort_if(DeuxFacteurs::obligatoire($u), 403, 'La double authentification est obligatoire pour votre profil.');
        $r->validate(['password' => 'required|current_password']);
        DeuxFacteurs::desactiver($u);
        Erp::journal('Désactivation de la double authentification', 'utilisateur', $u->id);

        return redirect('/securite')->with('ok', 'Double authentification désactivée.');
    }

    /**
     * Change le mot de passe et déconnecte les téléphones (jetons supprimés).
     * POST /securite/mot-de-passe
     */
    public function motDePasse(Request $r)
    {
        $r->validate(['actuel' => 'required|current_password', 'password' => ['required', 'confirmed', Password::defaults()]], ['actuel.current_password' => 'Le mot de passe actuel est incorrect.']);
        $u = $r->user();
        $u->update(['password' => $r->password]);
        $u->apresChangementMotDePasse();
        DB::table('sessions')->where('user_id', $u->id)->where('id', '!=', $r->session()->getId())->delete();
        Erp::journal('Changement de mot de passe', 'utilisateur', $u->id);

        return back()->with('ok', 'Mot de passe modifié. Vos autres appareils devront se reconnecter.');
    }

    /**
     * Préférences de notification : e-mail, WhatsApp (avec le numéro) et push.
     * POST /securite/notifications
     */
    public function notifications(Request $r)
    {
        $r->validate(['telephone' => 'nullable|string|max:30']);
        $numero = WhatsApp::numero($r->input('telephone'));
        if ($r->filled('telephone') && ! $numero) {
            return back()->withInput()->withErrors(['telephone' => 'Numéro invalide. Saisissez-le au format international, par exemple +243 81 000 0000.']);
        }
        if ($r->boolean('notifications_whatsapp') && ! $numero) {
            return back()->withInput()->withErrors(['telephone' => 'Indiquez votre numéro WhatsApp pour recevoir les notifications.']);
        }
        $r->user()->update(['notifications_email' => $r->boolean('notifications_email'), 'notifications_whatsapp' => $r->boolean('notifications_whatsapp'),
            'notifications_push' => $r->boolean('notifications_push'), 'telephone' => $numero]);

        return back()->with('ok', 'Préférences enregistrées.');
    }

    /**
     * Envoie un message WhatsApp de test au numéro enregistré.
     * POST /securite/whatsapp-test
     */
    public function testWhatsApp(Request $r)
    {
        $u = $r->user();
        if (! $u->telephone) {
            return back()->withErrors(['telephone' => "Enregistrez d'abord votre numéro WhatsApp."]);
        }
        if (! WhatsApp::envoyer($u->telephone, 'Message de test', "Si vous lisez ce message, les notifications WhatsApp d'Ekenge Pilote fonctionnent.")) {
            return back()->withErrors(['telephone' => "L'envoi a échoué. Vérifiez les réglages WHATSAPP_ du fichier .env (voir le README) et le journal storage/logs/laravel.log."]);
        }

        return back()->with('ok', WhatsApp::mode() === 'meta' ? "Message de test envoyé au +{$u->telephone}."
            : "Message généré, mais WhatsApp est en mode « log » : il est écrit dans storage/logs/laravel.log au lieu d'être envoyé. Voir le README pour brancher le compte WhatsApp.");
    }
}
