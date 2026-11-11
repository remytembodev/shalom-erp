<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Jalon extends Model
{
    protected $table = 'jalons';

    protected $guarded = [];

    public $timestamps = false;

    protected $casts = ['echeance' => 'date', 'montant' => 'float', 'atteint' => 'boolean'];

    public function projet()
    {
        return $this->belongsTo(Projet::class);
    }

    public function facture()
    {
        return $this->belongsTo(Facture::class);
    }
}
