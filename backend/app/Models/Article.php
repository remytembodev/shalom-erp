<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Article extends Model
{
    public const CATEGORIES = ['Caméras et enregistreurs', 'Câblage', 'Réseau et wifi', 'Alarme et détection', "Contrôle d'accès", 'Énergie', 'Consommables', 'Outillage', 'Autre'];

    public const UNITES = ['pièce', 'mètre', 'rouleau', 'boîte', 'lot', 'paire', 'litre'];

    protected $guarded = [];

    protected $casts = ['quantite' => 'float', 'cmp' => 'float', 'seuil' => 'float', 'actif' => 'boolean'];

    public function mouvements()
    {
        return $this->hasMany(MouvementStock::class)->orderByDesc('date')->orderByDesc('id');
    }

    public function valeur(): float
    {
        return round($this->quantite * $this->cmp, 2);
    }

    public function enRupture(): bool
    {
        return $this->quantite <= 0;
    }

    public function sousSeuil(): bool
    {
        return $this->seuil > 0 && $this->quantite <= $this->seuil;
    }

    public static function prochaineReference(): string
    {
        $n = (int) static::where('reference', 'like', 'ART-%')->get(['reference'])->map(fn ($a) => (int) substr($a->reference, 4))->max();

        return 'ART-'.str_pad((string) ($n + 1), 4, '0', STR_PAD_LEFT);
    }
}
