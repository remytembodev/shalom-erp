<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Api\SessionApiController;
use App\Models\CleBiometrique;
use App\Support\DeuxFacteurs;
use App\Support\Erp;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Connexion mobile par empreinte digitale.
 * Activation (après une connexion normale, mot de passe et code 2FA) : le serveur remet une clé aléatoire que le
 * téléphone range dans son coffre protégé par la biométrie. Connexion : le téléphone ne la relit qu'après l'empreinte,
 * puis l'échange contre un jeton de session. Le serveur ne garde que l'empreinte sha256 de la clé.
 */
class BiometrieController extends Controller
{
    /** Active l'empreinte sur ce téléphone. POST /api/biometrie/activer */
    public function activer(Request $r)
    {
        $d = $r->validate(['appareil' => 'nullable|string|max:120']);
        $cle = Str::random(64);
        $enregistree = CleBiometrique::create(['user_id' => $r->user()->id, 'empreinte' => CleBiometrique::empreinte($cle), 'appareil' => $d['appareil'] ?? null]);
        Erp::journal('Activation de la connexion par empreinte', 'utilisateur', $r->user()->id, $d['appareil'] ?? null);

        // La clé n'est transmise qu'ici, une seule fois ; le numéro sert à la désactiver sans redemander l'empreinte
        return response()->json(['cle' => $cle, 'id' => $enregistree->id], 201);
    }

    /** Désactive l'empreinte sur ce téléphone (son numéro), ou sur tous les téléphones du compte (sans numéro). POST /api/biometrie/desactiver */
    public function desactiver(Request $r)
    {
        $d = $r->validate(['id' => 'nullable|integer']);
        CleBiometrique::where('user_id', $r->user()->id)
            ->when($d['id'] ?? null, fn ($q, $id) => $q->whereKey($id))
            ->delete();
        Erp::journal('Désactivation de la connexion par empreinte', 'utilisateur', $r->user()->id);

        return response()->json(['ok' => true]);
    }

    /** Connexion avec la clé relue après l'empreinte. POST /api/connexion/empreinte */
    public function connexion(Request $r)
    {
        $d = $r->validate(['cle' => 'required|string|max:100', 'appareil' => 'nullable|string|max:60']);
        $cle = CleBiometrique::with('user')->where('empreinte', CleBiometrique::empreinte($d['cle']))->first();
        $u = $cle?->user;
        // Même message dans tous les cas d'échec : on ne dit pas pourquoi
        if (! $u || ! $u->actif || ($u->verrou_jusqua && $u->verrou_jusqua->isFuture()) || (DeuxFacteurs::obligatoire($u) && ! DeuxFacteurs::actif($u))) {
            return response()->json(['message' => "La connexion par empreinte n'est plus possible sur ce téléphone. Connectez-vous avec votre mot de passe.", 'empreinte_invalide' => true], 422);
        }
        $cle->update(['derniere_utilisation' => now()]);
        Erp::journal('Connexion mobile (empreinte)', 'utilisateur', $u->id);

        return SessionApiController::sessionMobile($u, $d['appareil'] ?? 'mobile');
    }
}
