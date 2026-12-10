<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Ligne d'un bon de commande ; liée à un article du stock quand la marchandise doit y entrer à la réception. */
class BonCommandeLigne extends Model
{
    protected $guarded = [];

    protected $casts = ['quantite' => 'float', 'prix' => 'float', 'quantite_recue' => 'float'];

    public function commande()
    {
        return $this->belongsTo(BonCommande::class, 'bon_commande_id');
    }

    public function article()
    {
        return $this->belongsTo(Article::class);
    }

    /** Montant de la ligne (quantité × prix unitaire), arrondi au centime. */
    public function montant(): float
    {
        return round($this->quantite * $this->prix, 2);
    }

    /** Quantité encore attendue. */
    public function reste(): float
    {
        return max(round($this->quantite - $this->quantite_recue, 3), 0);
    }
}
