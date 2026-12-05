<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Quantité reçue d'une ligne de commande lors d'une réception. */
class ReceptionLigne extends Model
{
    protected $guarded = [];

    protected $casts = ['quantite' => 'float'];

    public function ligne()
    {
        return $this->belongsTo(BonCommandeLigne::class, 'bon_commande_ligne_id');
    }
}
