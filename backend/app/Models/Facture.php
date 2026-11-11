<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Facture extends Model
{
    protected $table = 'factures';

    protected $guarded = [];

    protected $casts = ['date' => 'date', 'echeance' => 'date', 'total' => 'float', 'taxe_pct' => 'float', 'annulee' => 'boolean'];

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

    public function paiements()
    {
        return $this->hasMany(Operation::class)->where('annulee', false)->whereNull('annule_de');
    }

    public function paye(): float
    {
        return round((float) $this->paiements()->sum('montant_facture'), 2);
    }

    public function reste(): float
    {
        return $this->annulee ? 0.0 : max(round($this->total - $this->paye(), 2), 0);
    }

    public function statut(): string
    {
        if ($this->annulee) {
            return 'Annulée';
        }
        $paye = $this->paye();

        return $paye >= $this->total - 0.005 ? 'Payée' : ($paye > 0 ? 'Partielle' : 'Impayée');
    }

    public function enRetard(): bool
    {
        return $this->reste() > 0.005 && $this->echeance->lt(today());
    }
}
