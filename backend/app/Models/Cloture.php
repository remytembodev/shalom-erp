<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Clôture de caisse : solde théorique, solde compté, écart et justification. */
class Cloture extends Model
{
    protected $table = 'clotures';

    protected $guarded = [];

    protected $casts = ['date' => 'date', 'theorique' => 'float', 'compte_reel' => 'float', 'ecart' => 'float', 'annulee' => 'boolean'];

    // --- Relations ---
    public function compte()
    {
        return $this->belongsTo(Compte::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
