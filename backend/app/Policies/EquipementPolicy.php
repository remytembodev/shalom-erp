<?php

namespace App\Policies;

use App\Models\Equipement;
use App\Models\User;

/**
 * Autorisations sur Equipement : point d'entrée standard de Laravel (Gate::authorize, @can, $user->can).
 * La règle elle-même reste dans le modèle (visiblePar), pour être partagée avec les requêtes de liste
 * (portées « visibles ») et ne jamais diverger entre le web et l'API.
 */
class EquipementPolicy
{
    /** Voir la fiche. */
    public function view(User $u, Equipement $equipement): bool
    {
        return $equipement->visiblePar($u);
    }
}
