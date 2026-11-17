<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Budget prévu d'un projet pour un poste (main-d'œuvre, matériel…). */
class Budget extends Model
{
    protected $table = 'budgets';

    protected $guarded = [];

    public $timestamps = false;

    protected $casts = ['montant' => 'float'];
}
