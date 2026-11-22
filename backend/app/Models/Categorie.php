<?php

namespace App\Models;

use App\Models\Concerns\JournaliseModifications;
use Illuminate\Database\Eloquent\Model;

/** Catégorie de recette ou de dépense de la trésorerie. */
class Categorie extends Model
{
    use JournaliseModifications;

    protected $table = 'categories';

    protected $guarded = [];

    public $timestamps = false;
}
