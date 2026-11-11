<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Tiers extends Model
{
    protected $table = 'tiers';

    protected $guarded = [];

    public const ORIGINES = ['Recommandation', 'Réseaux sociaux', 'Terrain', 'Appel entrant', 'Site web', 'Autre'];

    public function commercial()
    {
        return $this->belongsTo(User::class, 'commercial_id');
    }

    public function opportunites()
    {
        return $this->hasMany(Opportunite::class);
    }

    public function interactions()
    {
        return $this->hasMany(Interaction::class)->orderByDesc('date')->orderByDesc('id');
    }

    public function relances()
    {
        return $this->hasMany(Relance::class)->orderBy('fait')->orderBy('echeance');
    }

    public function documents()
    {
        return $this->hasMany(Document::class);
    }

    /** Un commercial ne modifie que ses propres prospects (ou ceux non attribués). */
    public function modifiablePar(User $u): bool
    {
        return $u->peut('prospects', 'w') && ($u->role !== 'commercial' || ! $this->commercial_id || $this->commercial_id === $u->id);
    }
}
