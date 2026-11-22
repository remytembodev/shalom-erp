<?php

namespace App\Models;

use App\Models\Concerns\JournaliseModifications;
use Illuminate\Database\Eloquent\Model;

/** Budget prévu d'un projet pour un poste (main-d'œuvre, matériel…). */
class Budget extends Model
{
    use JournaliseModifications;

    protected $table = 'budgets';

    protected $guarded = [];

    public $timestamps = false;

    protected $casts = ['montant' => 'float'];
}
