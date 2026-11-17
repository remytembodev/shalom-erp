<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Montant prévu d'une catégorie pour un mois (prévu / réalisé). */
class Prevision extends Model
{
    protected $table = 'previsions';

    protected $guarded = [];

    public $timestamps = false;

    protected $casts = ['montant_usd' => 'float'];

    // --- Relations ---
    public function categorie()
    {
        return $this->belongsTo(Categorie::class);
    }
}
