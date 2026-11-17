<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Échange avec un client ou prospect (appel, visite, e-mail…). */
class Interaction extends Model
{
    protected $table = 'interactions';

    protected $guarded = [];

    public const TYPES = ['Appel', 'Visite', 'E-mail', 'Message', 'Réunion'];

    protected $casts = ['date' => 'date'];

    // --- Relations ---
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function tiers()
    {
        return $this->belongsTo(Tiers::class);
    }
}
