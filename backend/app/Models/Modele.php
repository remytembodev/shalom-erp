<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Modèle de projet : phases, tâches, budgets et jalons recopiés à la création d'un projet. */
class Modele extends Model
{
    protected $table = 'modeles';

    protected $guarded = [];

    protected $casts = ['contenu' => 'array'];
}
