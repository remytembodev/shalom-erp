<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Objectifs de prospection d'un commercial pour un mois (AAAA-MM). */
class ProgrammeProspection extends Model
{
    protected $table = 'prospection_programmes';

    protected $guarded = [];

    protected $casts = ['objectif_visites' => 'integer', 'objectif_appels' => 'integer', 'objectif_prospects' => 'integer'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
