<?php

namespace App\Models;

use App\Models\Concerns\JournaliseModifications;
use Illuminate\Database\Eloquent\Model;

/** Devis commercial rattaché à une opportunité ; le total TTC est calculé par App\Support\Vente::totalDevis. */
class Devis extends Model
{
    use JournaliseModifications;

    protected $table = 'devis';

    protected $guarded = [];

    public const STATUTS = ['Brouillon', 'Envoyé', 'Accepté', 'Refusé'];

    protected $casts = ['date' => 'date', 'valide_jusqu' => 'date', 'total' => 'float', 'remise_pct' => 'float', 'taxe_pct' => 'float'];

    /** Offre périmée : date de validité dépassée alors que le client n'a pas encore répondu. */
    public function expire(): bool
    {
        return $this->valide_jusqu !== null && $this->valide_jusqu->lt(today()) && in_array($this->statut, ['Brouillon', 'Envoyé'], true);
    }

    // --- Relations ---
    public function lignes()
    {
        return $this->hasMany(DevisLigne::class);
    }

    public function tiers()
    {
        return $this->belongsTo(Tiers::class);
    }

    public function opportunite()
    {
        return $this->belongsTo(Opportunite::class);
    }

    /** Somme des lignes avant remise et taxe. */
    public function sousTotal(): float
    {
        return round($this->lignes->sum(fn ($l) => $l->quantite * $l->prix), 2);
    }
}
