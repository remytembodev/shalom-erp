<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Dette extends Model
{
    protected $table = 'dettes';

    protected $guarded = [];

    protected $casts = ['echeance' => 'date', 'montant' => 'float', 'payee' => 'boolean'];

    public function tiers()
    {
        return $this->belongsTo(Tiers::class);
    }
}
