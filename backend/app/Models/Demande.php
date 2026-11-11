<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Demande extends Model
{
    protected $table = 'demandes';

    protected $guarded = [];

    protected $casts = ['date' => 'date', 'montant' => 'float'];

    public function demandeur()
    {
        return $this->belongsTo(User::class, 'demandeur_id');
    }

    public function valideur()
    {
        return $this->belongsTo(User::class, 'valideur_id');
    }

    public function projet()
    {
        return $this->belongsTo(Projet::class);
    }

    public function categorie()
    {
        return $this->belongsTo(Categorie::class);
    }
}
