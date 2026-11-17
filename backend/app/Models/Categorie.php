<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Catégorie de recette ou de dépense de la trésorerie. */
class Categorie extends Model
{
    protected $table = 'categories';

    protected $guarded = [];

    public $timestamps = false;
}
