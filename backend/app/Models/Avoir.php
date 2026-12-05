<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Avoir (note de crédit) : document numéroté AV-aaaa-nnnn qui réduit le montant dû d'une facture,
 * sans modifier la facture d'origine. S'annule (motif) mais ne se supprime pas.
 */
class Avoir extends Model
{
    protected $table = 'avoirs';

    protected $guarded = [];

    protected $casts = ['date' => 'date', 'montant' => 'float', 'annule' => 'boolean'];

    protected static function booted(): void
    {
        // La facture tient à jour son montant d'avoirs
        static::saved(fn (Avoir $a) => $a->facture?->recalculer());
    }

    public function facture()
    {
        return $this->belongsTo(Facture::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
