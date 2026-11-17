<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Commentaire sur une tâche. */
class Commentaire extends Model
{
    protected $table = 'commentaires';

    protected $guarded = [];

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
