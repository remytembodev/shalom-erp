<?php

namespace App\Models;

use App\Models\Concerns\JournaliseModifications;
use Illuminate\Database\Eloquent\Model;

/**
 * Article du stock : quantité, coût moyen pondéré (cmp) et seuil d'alerte ; la quantité ne change que par App\Support\Stock::mouvement.
 */
class Article extends Model
{
    use JournaliseModifications;

    public const CATEGORIES = ['Caméras et enregistreurs', 'Câblage', 'Réseau et wifi', 'Alarme et détection', "Contrôle d'accès", 'Énergie', 'Consommables', 'Outillage', 'Autre'];

    public const UNITES = ['pièce', 'mètre', 'rouleau', 'boîte', 'lot', 'paire', 'litre'];

    protected $guarded = [];

    protected $casts = ['quantite' => 'float', 'cmp' => 'float', 'seuil' => 'float', 'actif' => 'boolean'];

    // --- Relations ---
    public function mouvements()
    {
        return $this->hasMany(MouvementStock::class)->orderByDesc('date')->orderByDesc('id');
    }

    /** Valeur du stock de l'article au coût moyen. */
    public function valeur(): float
    {
        return round($this->quantite * $this->cmp, 2);
    }

    /** Vrai si la quantité est nulle ou négative. */
    public function enRupture(): bool
    {
        return $this->quantite <= 0;
    }

    /** Vrai si un seuil est défini et que la quantité l'a atteint. */
    public function sousSeuil(): bool
    {
        return $this->seuil > 0 && $this->quantite <= $this->seuil;
    }

    /** Prochaine référence libre ART-0001, ART-0002… */
    public static function prochaineReference(): string
    {
        $n = (int) static::where('reference', 'like', 'ART-%')->get(['reference'])->map(fn ($a) => (int) substr($a->reference, 4))->max();

        return 'ART-'.str_pad((string) ($n + 1), 4, '0', STR_PAD_LEFT);
    }
}
