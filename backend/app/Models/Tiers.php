<?php

namespace App\Models;

use App\Models\Concerns\JournaliseModifications;
use App\Support\Erp;
use Illuminate\Database\Eloquent\Model;

/**
 * Fiche prospect, client ou fournisseur. Visibilité selon la portée du droit « prospects » : ses fiches, son service ou toutes.
 */
class Tiers extends Model
{
    use JournaliseModifications;

    protected $table = 'tiers';

    protected $guarded = [];

    public const ORIGINES = ['Recommandation', 'Réseaux sociaux', 'Terrain', 'Appel entrant', 'Site web', 'Autre'];

    /** Délai de paiement des factures du client, en jours (le sien, sinon celui de l'entreprise). */
    public function delaiPaiement(): int
    {
        return $this->delai_paiement_jours ?? (int) Erp::param('delai_paiement_jours');
    }

    /** Pourcentage facturé à la commande quand une affaire est gagnée (le sien, sinon celui de l'entreprise). */
    public function acomptePct(): float
    {
        return $this->acompte_pct !== null ? (float) $this->acompte_pct : (float) Erp::param('acompte_pct');
    }

    // --- Relations ---

    /** Commercial responsable de la fiche (détermine la visibilité « ses fiches »). */
    public function commercial()
    {
        return $this->belongsTo(User::class, 'commercial_id');
    }

    public function opportunites()
    {
        return $this->hasMany(Opportunite::class);
    }

    public function interactions()
    {
        return $this->hasMany(Interaction::class)->orderByDesc('date')->orderByDesc('id');
    }

    public function relances()
    {
        return $this->hasMany(Relance::class)->orderBy('fait')->orderBy('echeance');
    }

    public function documents()
    {
        return $this->hasMany(Document::class);
    }

    /** Comptes de l'espace client (contacts invités à suivre leurs projets). */
    public function comptes()
    {
        return $this->hasMany(CompteClient::class)->orderBy('name');
    }

    /** Un commercial ne modifie que ses propres prospects (ou ceux non attribués). */
    /**
     * Fiches visibles selon la portée du profil : toutes, celles des commerciaux de son service, ou les siennes.
     * Les prospects pas encore attribués restent visibles pour qu'un commercial puisse les prendre en charge.
     */
    public static function visibles(User $u)
    {
        if (! $u->peut('prospects')) {
            return static::query()->whereRaw('1 = 0');
        }
        $ids = $u->perimetre('prospects');

        return static::query()->when($ids !== null, fn ($q) => $q->where(fn ($w) => $w->whereIn('commercial_id', $ids)->orWhereNull('commercial_id')));
    }

    /** Qui voit la fiche selon la portée de son droit (ses fiches, celles de son service, ou toutes). */
    public function visiblePar(User $u): bool
    {
        if (! $u->peut('prospects')) {
            return false;
        }
        $ids = $u->perimetre('prospects');

        return $ids === null || $this->commercial_id === null || in_array($this->commercial_id, $ids, true);
    }

    /** Droit en écriture sur les prospects et fiche visible. */
    public function modifiablePar(User $u): bool
    {
        return $u->peut('prospects', 'w') && $this->visiblePar($u);
    }
}
