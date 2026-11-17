<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Temps passé saisi sur une tâche. */
class Temps extends Model
{
    protected $table = 'temps';

    protected $guarded = [];

    protected $casts = ['date' => 'date', 'heures' => 'float'];

    // --- Relations ---
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function tache()
    {
        return $this->belongsTo(Tache::class);
    }
}
