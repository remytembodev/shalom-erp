<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Compte extends Model
{
    protected $table = 'comptes';

    protected $guarded = [];

    public const TYPES = ['caisse' => 'Caisse', 'banque' => 'Banque', 'mobile_money' => 'Mobile money'];

    public $timestamps = false;

    protected $casts = ['solde_initial' => 'float', 'seuil' => 'float'];

    public function operations()
    {
        return $this->hasMany(Operation::class);
    }

    /** Solde réel : solde d'ouverture + entrées − sorties (les annulations se compensent). */
    public function solde(?string $jusqua = null): float
    {
        $q = $this->operations();
        if ($jusqua) {
            $q->whereDate('date', '<=', $jusqua);
        }

        return round($this->solde_initial + (float) $q->selectRaw("COALESCE(SUM(CASE WHEN sens = 'entree' THEN montant ELSE -montant END), 0) s")->value('s'), 2);
    }

    public function sousSeuil(): bool
    {
        return $this->seuil !== null && $this->solde() < $this->seuil;
    }
}
