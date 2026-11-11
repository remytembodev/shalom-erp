<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Interaction extends Model
{
    protected $table = 'interactions';

    protected $guarded = [];

    public const TYPES = ['Appel', 'Visite', 'E-mail', 'Message', 'Réunion'];

    protected $casts = ['date' => 'date'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function tiers()
    {
        return $this->belongsTo(Tiers::class);
    }
}
