<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Le choix d'une personne dans un sondage (une ligne par réponse cochée). */
class SondageVote extends Model
{
    protected $guarded = [];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
