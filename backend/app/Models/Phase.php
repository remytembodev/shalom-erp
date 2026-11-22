<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Phase d'un projet (Études, Réalisation…). */
class Phase extends Model
{
    protected $table = 'phases';

    protected $guarded = [];

    public $timestamps = false;

    /** Projet auquel appartient la phase. */
    public function projet()
    {
        return $this->belongsTo(Projet::class);
    }
}
