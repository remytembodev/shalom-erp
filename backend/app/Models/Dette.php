<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Dette fournisseur à payer (échéancier). */
class Dette extends Model
{
    protected $table = 'dettes';

    protected $guarded = [];

    protected $casts = ['echeance' => 'date', 'montant' => 'float', 'payee' => 'boolean'];

    // --- Relations ---
    public function tiers()
    {
        return $this->belongsTo(Tiers::class);
    }
}
