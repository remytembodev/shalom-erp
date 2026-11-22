<?php

namespace App\Models;

use App\Models\Concerns\JournaliseModifications;
use Illuminate\Database\Eloquent\Model;

/** Opportunité commerciale : étape du pipeline, montant, probabilité, commercial. */
class Opportunite extends Model
{
    use JournaliseModifications;

    protected $table = 'opportunites';

    protected $guarded = [];

    public const ETAPES = ['Nouveau', 'Contacté', 'Besoin qualifié', 'Devis envoyé', 'Négociation', 'Gagné', 'Perdu'];

    public const MOTIFS = ['Prix', 'Délai', 'Concurrent', 'Sans suite', 'Autre'];

    protected $casts = ['date_prevue' => 'date', 'clos_le' => 'date', 'montant' => 'float'];

    // --- Relations ---
    public function tiers()
    {
        return $this->belongsTo(Tiers::class);
    }

    public function commercial()
    {
        return $this->belongsTo(User::class, 'commercial_id');
    }

    public function devis()
    {
        return $this->hasMany(Devis::class)->orderByDesc('id');
    }

    /** Vrai tant qu'elle n'est ni gagnée ni perdue. */
    public function ouverte(): bool
    {
        return ! in_array($this->etape, ['Gagné', 'Perdu']);
    }
}
