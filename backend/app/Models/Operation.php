<?php

namespace App\Models;

use App\Models\Concerns\JournaliseModifications;
use Illuminate\Database\Eloquent\Model;

/**
 * Opération de trésorerie (entrée ou sortie) sur un compte ; montant aussi converti en USD. Une erreur se corrige par une opération inverse (App\Support\Caisse::annuler), jamais par suppression.
 */
class Operation extends Model
{
    use JournaliseModifications;

    protected $table = 'operations';

    protected $guarded = [];

    public const MODES = ['Espèces', 'Virement', 'Chèque', 'Mobile money'];

    protected static function booted(): void
    {
        // Paiement, remboursement, annulation ou rétablissement : la facture tient à jour son montant encaissé
        static::saved(function (Operation $o) {
            if ($o->facture_id) {
                Facture::find($o->facture_id)?->recalculer();
            }
        });
    }

    protected $casts = ['date' => 'date', 'montant' => 'float', 'montant_usd' => 'float', 'montant_facture' => 'float', 'annulee' => 'boolean', 'rapproche_le' => 'date'];

    // --- Relations ---
    public function compte()
    {
        return $this->belongsTo(Compte::class);
    }

    public function categorie()
    {
        return $this->belongsTo(Categorie::class);
    }

    public function tiers()
    {
        return $this->belongsTo(Tiers::class);
    }

    public function projet()
    {
        return $this->belongsTo(Projet::class);
    }

    public function facture()
    {
        return $this->belongsTo(Facture::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /** Opérations réelles pour les rapports : ni annulées, ni écritures d'annulation, ni transferts internes. */
    public function scopeReelles($q)
    {
        return $q->where('annulee', false)->whereNull('annule_de')->whereNull('transfert_id');
    }
}
