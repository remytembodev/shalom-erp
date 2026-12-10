<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Bon de commande fournisseur : lignes en nombre libre, réceptions partielles ou totales, factures fournisseur rattachées. */
class BonCommande extends Model
{
    public const STATUTS = ['Brouillon', 'Commandé', 'Reçu partiellement', 'Reçu', 'Annulé'];

    /** Statuts où la marchandise peut encore arriver. */
    public const A_RECEVOIR = ['Commandé', 'Reçu partiellement'];

    protected $table = 'bons_commande';

    protected $guarded = [];

    protected $casts = ['date' => 'date', 'livraison_prevue' => 'date', 'total' => 'float'];

    // --- Relations ---
    public function tiers()
    {
        return $this->belongsTo(Tiers::class);
    }

    public function projet()
    {
        return $this->belongsTo(Projet::class);
    }

    public function auteur()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function lignes()
    {
        return $this->hasMany(BonCommandeLigne::class)->orderBy('id');
    }

    public function receptions()
    {
        return $this->hasMany(Reception::class)->orderByDesc('date')->orderByDesc('id');
    }

    public function factures()
    {
        return $this->hasMany(FactureFournisseur::class)->orderByDesc('date');
    }

    /** Valeur de ce qui a été reçu (quantité reçue × prix commandé). */
    public function valeurRecue(): float
    {
        return round($this->lignes->sum(fn ($l) => $l->quantite_recue * $l->prix), 2);
    }

    /** Total des factures fournisseur non annulées rattachées à la commande. */
    public function facture(): float
    {
        return round($this->factures->where('annulee', false)->sum('montant'), 2);
    }

    /** Vrai si la livraison prévue est passée et que tout n'est pas reçu. */
    public function enRetard(): bool
    {
        return in_array($this->statut, self::A_RECEVOIR, true) && $this->livraison_prevue && $this->livraison_prevue->lt(today());
    }

    /** Un bon ne se modifie que tant qu'il est en brouillon (pas encore envoyé au fournisseur). */
    public function modifiable(): bool
    {
        return $this->statut === 'Brouillon';
    }

    /** Classe du badge de statut. */
    public function ton(): string
    {
        return ['Brouillon' => '', 'Commandé' => 'marque', 'Reçu partiellement' => 'alerte', 'Reçu' => 'ok', 'Annulé' => 'danger'][$this->statut] ?? '';
    }
}
