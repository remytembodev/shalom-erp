<?php

namespace App\Policies;

use App\Models\Tiers;
use App\Models\User;

/**
 * Autorisations sur Tiers : point d'entrée standard de Laravel (Gate::authorize, @can, $user->can).
 * La règle elle-même reste dans le modèle (visiblePar, modifiablePar), pour être partagée avec les requêtes de liste
 * (portées « visibles ») et ne jamais diverger entre le web et l'API.
 */
class TiersPolicy
{
    /** Voir la fiche. */
    public function view(User $u, Tiers $tiers): bool
    {
        return $tiers->visiblePar($u);
    }

    /** La modifier. */
    public function update(User $u, Tiers $tiers): bool
    {
        return $tiers->modifiablePar($u);
    }
}
