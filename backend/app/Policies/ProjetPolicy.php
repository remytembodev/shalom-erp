<?php

namespace App\Policies;

use App\Models\Projet;
use App\Models\User;

/**
 * Autorisations sur Projet : point d'entrée standard de Laravel (Gate::authorize, @can, $user->can).
 * La règle elle-même reste dans le modèle (visiblePar, modifiablePar, financesVisiblesPar), pour être partagée avec les requêtes de liste
 * (portées « visibles ») et ne jamais diverger entre le web et l'API.
 */
class ProjetPolicy
{
    /** Voir la fiche. */
    public function view(User $u, Projet $projet): bool
    {
        return $projet->visiblePar($u);
    }

    /** La modifier. */
    public function update(User $u, Projet $projet): bool
    {
        return $projet->modifiablePar($u);
    }

    /** Voir son budget, ses coûts et sa marge. */
    public function voirFinances(User $u, Projet $projet): bool
    {
        return $projet->financesVisiblesPar($u);
    }
}
