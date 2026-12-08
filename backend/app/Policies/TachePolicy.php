<?php

namespace App\Policies;

use App\Models\Tache;
use App\Models\User;

/**
 * Autorisations sur Tache : point d'entrée standard de Laravel (Gate::authorize, @can, $user->can).
 * La règle elle-même reste dans le modèle (visiblePar, saisissablePar), pour être partagée avec les requêtes de liste
 * (portées « visibles ») et ne jamais diverger entre le web et l'API.
 */
class TachePolicy
{
    /** Voir la fiche. */
    public function view(User $u, Tache $tache): bool
    {
        return $tache->visiblePar($u);
    }

    /** Y saisir son travail (statut, temps, photos, commentaires). */
    public function saisir(User $u, Tache $tache): bool
    {
        return $tache->saisissablePar($u);
    }
}
