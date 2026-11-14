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
    /**
     * Fiches visibles selon la portée du profil : toutes, celles des commerciaux de son service, ou les siennes.
     * Les prospects pas encore attribués restent visibles pour qu'un commercial puisse les prendre en charge.
     */
    public static function visibles(User $u)
    {
        if (! $u->peut('prospects')) {
            return static::query()->whereRaw('1 = 0');
        }
        $ids = $u->perimetre('prospects');

        return static::query()->when($ids !== null, fn ($q) => $q->where(fn ($w) => $w->whereIn('commercial_id', $ids)->orWhereNull('commercial_id')));
    }

    public function visiblePar(User $u): bool
    {
        if (! $u->peut('prospects')) {
            return false;
        }
        $ids = $u->perimetre('prospects');

        return $ids === null || $this->commercial_id === null || in_array($this->commercial_id, $ids, true);
    }

    public function modifiablePar(User $u): bool
    {
        return $u->peut('prospects', 'w') && $this->visiblePar($u);
    }
}
