<?php

namespace App\Policies;

use App\Models\Intervention;
use App\Models\User;

/**
 * Autorisations sur Intervention : point d'entrée standard de Laravel (Gate::authorize, @can, $user->can).
 * La règle elle-même reste dans le modèle (visiblePar, modifiablePar, saisissablePar), pour être partagée avec les requêtes de liste
 * (portées « visibles ») et ne jamais diverger entre le web et l'API.
 */
class InterventionPolicy
{
    /** Voir la fiche. */
    public function view(User $u, Intervention $intervention): bool
    {
        return $intervention->visiblePar($u);
    }

    /** La modifier. */
    public function update(User $u, Intervention $intervention): bool
    {
        return $intervention->modifiablePar($u);
    }

    /** Y saisir son travail (statut, temps, photos, commentaires). */
    public function saisir(User $u, Intervention $intervention): bool
    {
        return $intervention->saisissablePar($u);
    }
}
