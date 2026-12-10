<?php

namespace App\Models;

use App\Models\Concerns\JournaliseModifications;
use Carbon\Carbon;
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

    /** Nombre de jours avant l'échéance où le contrat est signalé « à renouveler ». */
    public const ALERTE_FIN_JOURS = 30;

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

    /** Actif mais arrivé à échéance : à renouveler ou à clore. */
    public function echu(): bool
    {
        return $this->statut === 'Actif' && $this->date_fin !== null && $this->date_fin->lt(today());
    }

    /** Échéance dans les 30 prochains jours. */
    public function finProche(): bool
    {
        return $this->statut === 'Actif' && $this->date_fin !== null && $this->date_fin->between(today(), today()->addDays(self::ALERTE_FIN_JOURS));
    }

    /** Durée d'une période de contrat, en mois (pour le renouvellement) : celle du contrat d'origine, 12 mois à défaut. */
    public function dureeMois(): int
    {
        if (! $this->date_fin) {
            return 12;
        }

        return max(1, (int) round($this->date_debut->floatDiffInMonths($this->date_fin->copy()->addDay())));
    }

    /**
     * Prochaine période à facturer : elle suit la dernière période déjà facturée (factures non annulées),
     * ou commence au début du contrat ; elle dure une périodicité, sans dépasser la fin du contrat.
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    public function prochainePeriode(): array
    {
        $derniere = $this->factures()->where('annulee', false)->max('periode_fin');
        $debut = $derniere ? Carbon::parse($derniere)->addDay()->startOfDay() : $this->date_debut->copy();

        return [$debut, $this->finDePeriode($debut)];
    }

    private function finDePeriode(Carbon $debut): Carbon
    {
        $fin = $debut->copy()->addMonthsNoOverflow($this->periodicite_mois)->subDay();

        return $this->date_fin && $fin->gt($this->date_fin) ? $this->date_fin->copy() : $fin;
    }

    /** Nombre de périodes déjà commencées et pas encore facturées (0 si le contrat n'a pas de montant). */
    public function periodesAFacturer(): int
    {
        if ($this->montant <= 0) {
            return 0;
        }
        [$debut] = $this->prochainePeriode();
        $n = 0;
        while ($debut->lte(today()) && (! $this->date_fin || $debut->lte($this->date_fin)) && $n < 120) {
            $n++;
            $debut = $this->finDePeriode($debut)->addDay();
        }

        return $n;
    }

    /** Libellé de la fréquence des visites (« Trimestrielle », « Tous les 5 mois »…). */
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

    /** Visible par qui a le droit « maintenance », dans son périmètre : technicien du contrat ou commercial du client (périmètre null = tout voir). */
    public function visiblePar(User $u): bool
    {
        if (! $u->peut('maintenance')) {
            return false;
        }
        $ids = $u->perimetre('maintenance');

        return $ids === null || in_array($this->technicien_id, $ids, true) || in_array($this->tiers?->commercial_id, $ids, true);
    }

    /** Modifiable par qui le voit et a le droit d'écriture sur la maintenance. */
    public function modifiablePar(User $u): bool
    {
        return $u->peut('maintenance', 'w') && $this->visiblePar($u);
    }
}
