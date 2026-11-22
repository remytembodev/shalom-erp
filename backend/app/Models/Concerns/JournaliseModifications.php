<?php

namespace App\Models\Concerns;

use App\Support\Erp;

/**
 * Inscrit au journal d'audit l'ancienne et la nouvelle valeur de chaque champ modifié.
 * Rien n'est ainsi perdu par une modification : l'administrateur retrouve la valeur d'avant et peut la remettre.
 */
trait JournaliseModifications
{
    /** Champs techniques ou secrets jamais recopiés dans le journal. */
    private static array $champsIgnores = ['updated_at', 'created_at', 'password', 'remember_token', 'deux_facteurs_secret', 'deux_facteurs_secours',
        'deux_facteurs_dernier_pas', 'tentatives', 'verrou_jusqua', 'derniere_connexion', 'confidentialite_acceptee_le', 'confidentialite_version', 'echecs', 'email_verified_at',
        // Stock : la quantité et le coût moyen ne changent que par des mouvements, déjà tracés
        'quantite', 'cmp'];

    protected static function bootJournaliseModifications(): void
    {
        static::updating(function ($m) {
            $detail = Erp::ecarts($m, self::$champsIgnores);
            if ($detail !== '') {
                Erp::journal('Valeurs modifiées', $m->getTable(), $m->getKey(), $detail);
            }
        });
    }
}
