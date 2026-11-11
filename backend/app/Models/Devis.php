<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Devis extends Model
{
    protected $table = 'devis';

    protected $guarded = [];

    public const STATUTS = ['Brouillon', 'Envoyé', 'Accepté', 'Refusé'];

    protected $casts = ['date' => 'date', 'total' => 'float', 'remise_pct' => 'float', 'taxe_pct' => 'float'];

    public function lignes()
    {
        return $this->hasMany(DevisLigne::class);
    }

    public function tiers()
    {
        return $this->belongsTo(Tiers::class);
    }

    public function opportunite()
    {
        return $this->belongsTo(Opportunite::class);
    }

    public function sousTotal(): float
    {
        return round($this->lignes->sum(fn ($l) => $l->quantite * $l->prix), 2);
    }
}
