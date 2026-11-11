<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Hash;

/** Vérification des identifiants avec verrouillage après 5 échecs (web et mobile). */
class Connexion
{
    public const MAX_ECHECS = 5;

    public const VERROU_MINUTES = 15;

    /** @return array{0: ?User, 1: ?string} utilisateur ou message d'erreur */
    public static function tenter(?string $email, ?string $mdp): array
    {
        $u = User::where('email', mb_strtolower(trim((string) $email)))->first();
        if (! $u || ! $u->actif) {
            return [null, 'Identifiant ou mot de passe incorrect.'];
        }
        if ($u->verrou_jusqua && $u->verrou_jusqua->isFuture()) {
            return [null, 'Compte verrouillé après '.self::MAX_ECHECS.' échecs. Réessayez dans '.self::VERROU_MINUTES.' minutes.'];
        }
        if (! Hash::check((string) $mdp, $u->password)) {
            $echecs = $u->echecs + 1;
            $verrou = $echecs >= self::MAX_ECHECS;
            $u->update(['echecs' => $verrou ? 0 : $echecs, 'verrou_jusqua' => $verrou ? now()->addMinutes(self::VERROU_MINUTES) : null]);
            \App\Models\Journal::create(['user_id' => $u->id, 'action' => 'Échec de connexion', 'entite' => 'utilisateur', 'entite_id' => $u->id, 'created_at' => now()]);

            return [null, 'Identifiant ou mot de passe incorrect.'];
        }
        // Avec la double authentification, le compteur n'est remis à zéro qu'après un code correct
        if (! DeuxFacteurs::actif($u)) {
            self::reussite($u);
        }

        return [$u, null];
    }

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
