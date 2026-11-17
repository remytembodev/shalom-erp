<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Ligne d'une facture. */
class FactureLigne extends Model
{
    protected $table = 'facture_lignes';

    protected $guarded = [];

    public $timestamps = false;

    protected $casts = ['quantite' => 'float', 'prix' => 'float'];
}
