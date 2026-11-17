<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Ligne d'un devis (désignation, quantité, prix). */
class DevisLigne extends Model
{
    protected $table = 'devis_lignes';

    protected $guarded = [];

    public $timestamps = false;

    protected $casts = ['quantite' => 'float', 'prix' => 'float'];
}
