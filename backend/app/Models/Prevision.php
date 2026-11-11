<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Prevision extends Model
{
    protected $table = 'previsions';

    protected $guarded = [];

    public $timestamps = false;

    protected $casts = ['montant_usd' => 'float'];

    public function categorie()
    {
        return $this->belongsTo(Categorie::class);
    }
}
