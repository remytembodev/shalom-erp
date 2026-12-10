<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Sondage posé dans une conversation : une question, 2 à 10 réponses, un ou plusieurs choix par personne. */
class Sondage extends Model
{
    protected $guarded = [];

    protected $casts = ['multiple' => 'boolean', 'clos_le' => 'datetime'];

    public function message()
    {
        return $this->belongsTo(Message::class);
    }

    public function options()
    {
        return $this->hasMany(SondageOption::class)->orderBy('ordre');
    }

    public function votes()
    {
        return $this->hasMany(SondageVote::class);
    }

    /** Sondage fermé : plus de vote possible (il peut être rouvert par son auteur). */
    public function estClos(): bool
    {
        return $this->clos_le !== null;
    }
}
