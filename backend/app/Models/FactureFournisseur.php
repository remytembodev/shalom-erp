<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Facture reçue d'un fournisseur ; son enregistrement crée la dette à payer (échéancier de la trésorerie). */
class FactureFournisseur extends Model
{
    protected $table = 'factures_fournisseur';

    protected $guarded = [];

    protected $casts = ['date' => 'date', 'echeance' => 'date', 'montant' => 'float', 'annulee' => 'boolean'];

    public function tiers()
    {
        return $this->belongsTo(Tiers::class);
    }

    public function commande()
    {
        return $this->belongsTo(BonCommande::class, 'bon_commande_id');
    }

    public function dette()
    {
        return $this->belongsTo(Dette::class);
    }

    /** Payée quand la dette fournisseur qu'elle a créée est soldée. */
    public function payee(): bool
    {
        return (bool) $this->dette?->payee;
    }

    /** Libellé de l'état : Annulée, Payée, En retard ou À payer. */
    public function etat(): string
    {
        return match (true) {
            $this->annulee => 'Annulée',
            $this->payee() => 'Payée',
            $this->echeance->lt(today()) => 'En retard',
            default => 'À payer',
        };
    }
}
