<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Réaction rapide (👍, ❤️…) d'une personne sur un message. */
class MessageReaction extends Model
{
    protected $guarded = [];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
