<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Mouvement de stock (entrée, sortie, retour, inventaire) avec quantité signée, valeur et stock après mouvement.
 */
class MouvementStock extends Model
{
    public const TYPES = ['entree' => 'Entrée', 'sortie' => 'Sortie', 'retour' => 'Retour de chantier', 'inventaire' => 'Inventaire'];

    protected $table = 'mouvements_stock';

    protected $guarded = [];

    protected $casts = ['date' => 'date', 'quantite' => 'float', 'prix_unitaire' => 'float', 'valeur' => 'float', 'stock_apres' => 'float', 'annule' => 'boolean'];

    // --- Relations ---
    public function article()
    {
        return $this->belongsTo(Article::class);
    }

    public function projet()
    {
        return $this->belongsTo(Projet::class);
    }

    public function tiers()
    {
        return $this->belongsTo(Tiers::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /** Libellé lisible du type de mouvement. */
    public function libelleType(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }
}
