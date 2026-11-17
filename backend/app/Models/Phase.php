<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Phase d'un projet (Études, Réalisation…). */
class Phase extends Model
{
    protected $table = 'phases';

    protected $guarded = [];

    public $timestamps = false;
}
