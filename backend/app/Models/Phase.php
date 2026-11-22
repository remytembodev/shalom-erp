<?php

namespace App\Models;

use App\Models\Concerns\JournaliseModifications;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Phase d'un projet (Études, Réalisation…). */
class Phase extends Model
{
    use JournaliseModifications;

    // Une phase supprimée reste restaurable par l'administrateur (avec ses tâches)
    use SoftDeletes;

    protected $casts = ['taches_detachees' => 'array'];

    protected $table = 'phases';

    protected $guarded = [];

    public $timestamps = false;

    /** Projet auquel appartient la phase. */
    public function projet()
    {
        return $this->belongsTo(Projet::class);
    }
}
