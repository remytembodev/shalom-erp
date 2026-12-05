<?php

namespace App\Policies;

use App\Models\Courrier;
use App\Models\User;

/**
 * Autorisations sur Courrier : point d'entrée standard de Laravel (Gate::authorize, @can, $user->can).
 * La règle elle-même reste dans le modèle (visiblePar, traitablePar, reaffectablePar, annotablePar), pour être partagée avec les requêtes de liste
 * (portées « visibles ») et ne jamais diverger entre le web et l'API.
 */
class CourrierPolicy
{
    /** Voir la fiche. */
    public function view(User $u, Courrier $courrier): bool
    {
        return $courrier->visiblePar($u);
    }

    /** Le traiter (statut, réponse). */
    public function traiter(User $u, Courrier $courrier): bool
    {
        return $courrier->traitablePar($u);
    }

    /** Le confier à un autre service. */
    public function reaffecter(User $u, Courrier $courrier): bool
    {
        return $courrier->reaffectablePar($u);
    }

    /** Y ajouter une annotation. */
    public function annoter(User $u, Courrier $courrier): bool
    {
        return $courrier->annotablePar($u);
    }
}
