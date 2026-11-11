<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Modele extends Model
{
    protected $table = 'modeles';

    protected $guarded = [];

    protected $casts = ['contenu' => 'array'];
}
