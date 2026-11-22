<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Modèle de projet : phases, tâches, budgets et jalons recopiés à la création d'un projet. */
class Modele extends Model
{
    protected $table = 'modeles';

    // Un modèle supprimé reste restaurable par l'administrateur
    use SoftDeletes;

    protected $guarded = [];

    protected $casts = ['contenu' => 'array'];
}
