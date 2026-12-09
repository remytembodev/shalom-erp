<?php

namespace App\Models;

use App\Models\Concerns\JournaliseModifications;
use Illuminate\Database\Eloquent\Model;

/** Échange avec un client ou prospect (appel, visite, e-mail…). */
class Interaction extends Model
{
    use JournaliseModifications; // l'ancien compte rendu reste au journal d'audit

    protected $table = 'interactions';

    protected $guarded = [];

    public const TYPES = ['Appel', 'Visite', 'E-mail', 'Message', 'Réunion'];

    protected $casts = ['date' => 'date'];

    /** Son auteur peut corriger son échange ; l'administrateur peut corriger tous les échanges. */
    public function modifiablePar(User $u): bool
    {
        return $u->estAdmin() || $this->user_id === $u->id;
    }

    /** Vrai si l'échange a été corrigé après sa saisie (affiché « modifié »). */
    public function modifie(): bool
    {
        return $this->updated_at && $this->created_at && $this->updated_at->gt($this->created_at->copy()->addMinute());
    }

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
