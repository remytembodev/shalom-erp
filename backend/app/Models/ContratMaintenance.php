<?php

namespace App\Models;

use App\Models\Concerns\JournaliseModifications;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Contrat de maintenance d'un client : visites préventives à intervalle régulier, équipements couverts,
 * délai de dépannage promis et montant facturé par période. Visibilité : droit « maintenance » et sa portée.
 */
class ContratMaintenance extends Model
{
    use JournaliseModifications;

    protected $table = 'contrats_maintenance';

    protected $guarded = [];

    public const STATUTS = ['Actif', 'Suspendu', 'Terminé'];

    /** Périodicité en mois => libellé. */
    public const PERIODICITES = [1 => 'Mensuelle', 3 => 'Trimestrielle', 6 => 'Semestrielle', 12 => 'Annuelle'];

    protected $casts = ['date_debut' => 'date', 'date_fin' => 'date', 'prochaine_visite' => 'date', 'montant' => 'float'];

    public function tiers()
    {
        return $this->belongsTo(Tiers::class);
    }

    public function technicien()
    {
        return $this->belongsTo(User::class, 'technicien_id');
    }

    public function equipements()
    {
        return $this->hasMany(Equipement::class, 'contrat_id');
    }

    public function interventions()
    {
        return $this->hasMany(Intervention::class, 'contrat_id');
    }

    public function factures()
    {
        return $this->hasMany(Facture::class, 'contrat_id');
    }

    /** En vigueur aujourd'hui : actif, commencé, pas encore échu. */
    public function enVigueur(): bool
    {
        return $this->statut === 'Actif' && $this->date_debut->lte(today()) && (! $this->date_fin || $this->date_fin->gte(today()));
    }

    public function libellePeriodicite(): string
    {
        return self::PERIODICITES[$this->periodicite_mois] ?? "Tous les {$this->periodicite_mois} mois";
    }

    /** Contrats que l'utilisateur peut voir (portée « ses dossiers » : clients dont il a la charge, contrats dont il est le technicien). */
    public static function visibles(User $u): Builder
    {
        abort_unless($u->peut('maintenance'), 403);
        $ids = $u->perimetre('maintenance');

        return static::query()->when($ids !== null, fn ($q) => $q->where(fn ($w) => $w->whereIn('technicien_id', $ids)
            ->orWhereHas('tiers', fn ($t) => $t->whereIn('commercial_id', $ids))));
    }

    public function visiblePar(User $u): bool
    {
        if (! $u->peut('maintenance')) {
            return false;
        }
        $ids = $u->perimetre('maintenance');

        return $ids === null || in_array($this->technicien_id, $ids, true) || in_array($this->tiers?->commercial_id, $ids, true);
    }

    public function modifiablePar(User $u): bool
    {
        return $u->peut('maintenance', 'w') && $this->visiblePar($u);
    }
}
