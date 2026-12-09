<?php

namespace App\Support;

use App\Models\CompteClient;
use App\Models\Journal;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

/** Vérification des identifiants avec verrouillage après 5 échecs (web et mobile). */
class Connexion
{
    public const MAX_ECHECS = 5;

    public const VERROU_MINUTES = 15;

    /** Messages volontairement identiques, que le compte existe ou non : rien n'aide à deviner une adresse valide. */
    public const MSG_INCORRECT = 'Identifiant ou mot de passe incorrect.';

    public const MSG_ATTENDRE = 'Connexion impossible pour le moment. Réessayez plus tard.';

    /** Empreinte factice : une adresse inconnue coûte le même temps de calcul qu'une adresse réelle. */
    private const LEURRE = '$2y$12$fVPh.DJ/3xEzaj6/HlcVpeFy4cLZqygIgajbdWkg4VwnsRD8aR/7.';

    /**
     * $clients : accepte aussi un compte de l'espace client (adresse inconnue du personnel).
     *
     * @return array{0: User|CompteClient|null, 1: ?string} compte ou message d'erreur
     */
    public static function tenter(?string $email, ?string $mdp, bool $clients = false): array
    {
        $adresse = mb_strtolower(trim((string) $email));
        // Limite par adresse, y compris pour une adresse inconnue : le comportement ne trahit pas l'existence d'un compte
        $cle = 'connexion:'.sha1($adresse);
        if (RateLimiter::tooManyAttempts($cle, self::MAX_ECHECS)) {
            return [null, self::MSG_ATTENDRE];
        }
        $u = User::where('email', $adresse)->first();
        if (! $u && $clients && $adresse !== '') {
            $u = CompteClient::where('email', $adresse)->first();
        }
        // Un compte client sans mot de passe n'a pas encore accepté son invitation
        if (! $u || ! $u->actif || ! $u->password) {
            Hash::check((string) $mdp, self::LEURRE);
            RateLimiter::hit($cle, self::VERROU_MINUTES * 60);

            return [null, self::MSG_INCORRECT];
        }
        if ($u->verrou_jusqua && $u->verrou_jusqua->isFuture()) {
            Hash::check((string) $mdp, self::LEURRE);

            return [null, self::MSG_ATTENDRE];
        }
        if (! Hash::check((string) $mdp, $u->password)) {
            $echecs = $u->echecs + 1;
            $verrou = $echecs >= self::MAX_ECHECS;
            $u->update(['echecs' => $verrou ? 0 : $echecs, 'verrou_jusqua' => $verrou ? now()->addMinutes(self::VERROU_MINUTES) : null]);
            $client = $u instanceof CompteClient;
            Journal::create(['user_id' => $client ? null : $u->id, 'action' => 'Échec de connexion'.($client ? ' (espace client)' : ''), 'entite' => $client ? 'compte_client' : 'utilisateur', 'entite_id' => $u->id, 'created_at' => now()]);

            return [null, self::MSG_INCORRECT];
        }
        if ($u instanceof CompteClient) {
            $u->forceFill(['echecs' => 0, 'verrou_jusqua' => null, 'derniere_connexion' => now()])->save();

            return [$u, null];
        }
        // Avec la double authentification, le compteur n'est remis à zéro qu'après un code correct
        if (! DeuxFacteurs::actif($u)) {
            self::reussite($u);
        }

        return [$u, null];
    }

    /** Remet à zéro le compteur d'échecs après une connexion réussie. */
    public static function reussite(User $u): void
    {
        $u->forceFill(['echecs' => 0, 'verrou_jusqua' => null])->save();
    }

    /** Un code de double authentification refusé compte comme un échec de connexion. Renvoie true si le compte vient d'être verrouillé. */
    public static function echecCode(User $u): bool
    {
        $echecs = $u->echecs + 1;
        $verrou = $echecs >= self::MAX_ECHECS;
        $u->forceFill(['echecs' => $verrou ? 0 : $echecs, 'verrou_jusqua' => $verrou ? now()->addMinutes(self::VERROU_MINUTES) : null])->save();
        Erp::journal('Code de double authentification refusé', 'utilisateur', $u->id);

        return $verrou;
    }
}
