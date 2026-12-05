<?php

namespace App\Models;

use App\Models\Concerns\JournaliseModifications;
use Illuminate\Database\Eloquent\Model;

/** Facture client : lignes, paiements (opérations de trésorerie), reste à encaisser et statut calculés. */
class Facture extends Model
{
    use JournaliseModifications;

    protected $table = 'factures';

    protected $guarded = [];

    protected $casts = ['date' => 'date', 'echeance' => 'date', 'total' => 'float', 'taxe_pct' => 'float', 'annulee' => 'boolean', 'periode_debut' => 'date', 'periode_fin' => 'date'];

    // --- Relations ---
    public function lignes()
    {
        return $this->hasMany(FactureLigne::class);
    }

    public function tiers()
    {
        return $this->belongsTo(Tiers::class);
    }

    public function projet()
    {
        return $this->belongsTo(Projet::class);
    }

    /** Encaissements valides (hors opérations annulées). */
    public function paiements()
    {
        return $this->hasMany(Operation::class)->where('annulee', false)->whereNull('annule_de');
    }

    /** Montant déjà encaissé dans la devise de la facture. */
    public function paye(): float
    {
        return round((float) $this->paiements()->sum('montant_facture'), 2);
    }

    /** Reste à encaisser (0 pour une facture annulée). */
    public function reste(): float
    {
        return $this->annulee ? 0.0 : max(round($this->total - $this->paye(), 2), 0);
    }

    /** Statut calculé : Annulée, Payée, Partielle ou Impayée. */
    public function statut(): string
    {
        if ($this->annulee) {
            return 'Annulée';
        }
        $paye = $this->paye();

        return $paye >= $this->total - 0.005 ? 'Payée' : ($paye > 0 ? 'Partielle' : 'Impayée');
    }

    /** Reste à payer et échéance dépassée. */
    public function enRetard(): bool
    {
        return $this->reste() > 0.005 && $this->echeance->lt(today());
    }
}
