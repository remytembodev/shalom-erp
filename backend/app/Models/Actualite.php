<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Actualité de chantier publiée par l'équipe pour le client : un texte et des photos. */
class Actualite extends Model
{
    protected $table = 'actualites';

    protected $guarded = [];

    public function projet()
    {
        return $this->belongsTo(Projet::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function photos()
    {
        return $this->hasMany(ActualitePhoto::class)->orderBy('id');
    }
}
