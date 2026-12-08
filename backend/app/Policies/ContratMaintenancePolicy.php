<?php

namespace App\Policies;

use App\Models\ContratMaintenance;
use App\Models\User;

/**
 * Autorisations sur ContratMaintenance : point d'entrée standard de Laravel (Gate::authorize, @can, $user->can).
 * La règle elle-même reste dans le modèle (visiblePar, modifiablePar), pour être partagée avec les requêtes de liste
 * (portées « visibles ») et ne jamais diverger entre le web et l'API.
 */
class ContratMaintenancePolicy
{
    /** Voir la fiche. */
    public function view(User $u, ContratMaintenance $contratMaintenance): bool
    {
        return $contratMaintenance->visiblePar($u);
    }

    /** La modifier. */
    public function update(User $u, ContratMaintenance $contratMaintenance): bool
    {
        return $contratMaintenance->modifiablePar($u);
    }
}
