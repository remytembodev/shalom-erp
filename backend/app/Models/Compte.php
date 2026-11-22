<?php

namespace App\Models;

use App\Models\Concerns\JournaliseModifications;
use Illuminate\Database\Eloquent\Model;

/** Compte de trésorerie : caisse, banque ou mobile money, dans une devise (USD ou CDF). */
class Compte extends Model
{
    use JournaliseModifications;

    protected $table = 'comptes';

    protected $guarded = [];

    public const TYPES = ['caisse' => 'Caisse', 'banque' => 'Banque', 'mobile_money' => 'Mobile money'];

    public $timestamps = false;

    protected $casts = ['solde_initial' => 'float', 'seuil' => 'float'];

    // --- Relations ---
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

    /** Vrai si le solde est passé sous le seuil d'alerte du compte. */
    public function sousSeuil(): bool
    {
        return $this->seuil !== null && $this->solde() < $this->seuil;
    }
}
