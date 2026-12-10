<?php

namespace App\Models;

use App\Models\Concerns\JournaliseModifications;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Équipement installé chez un client (caméra, enregistreur, centrale d'alarme…) : numéro de série, emplacement,
 * date de pose, fin de garantie, contrat qui le couvre et historique de ses interventions.
 */
class Equipement extends Model
{
    use JournaliseModifications;

    protected $table = 'equipements';

    protected $guarded = [];

    public const STATUTS = ['En service', 'En panne', 'Retiré'];

    protected $casts = ['date_pose' => 'date', 'fin_garantie' => 'date'];

    public function tiers()
    {
        return $this->belongsTo(Tiers::class);
    }

    public function contrat()
    {
        return $this->belongsTo(ContratMaintenance::class, 'contrat_id');
    }

    public function projet()
    {
        return $this->belongsTo(Projet::class);
    }

    public function interventions()
    {
        return $this->hasMany(Intervention::class)->orderByDesc('id');
    }

    /** Encore sous garantie aujourd'hui (fin de garantie renseignée et non dépassée). */
    public function sousGarantie(): bool
    {
        return $this->fin_garantie !== null && $this->fin_garantie->gte(today());
    }

    /** Nom lisible : « Caméra dôme Hikvision DS-2CD… (Hall d'entrée) ». */
    public function libelle(): string
    {
        return trim($this->designation.' '.implode(' ', array_filter([$this->marque, $this->modele]))).($this->emplacement ? " ({$this->emplacement})" : '');
    }

    /** Équipements visibles : mêmes règles que les contrats (clients dont on a la charge en portée « ses dossiers »). */
    public static function visibles(User $u): Builder
    {
        abort_unless($u->peut('maintenance'), 403);
        $ids = $u->perimetre('maintenance');

        return static::query()->when($ids !== null, fn ($q) => $q->where(fn ($w) => $w->whereHas('tiers', fn ($t) => $t->whereIn('commercial_id', $ids))
            ->orWhereHas('contrat', fn ($c) => $c->whereIn('technicien_id', $ids))));
    }

    /** Visible dans le périmètre « maintenance » : commercial du client ou technicien du contrat qui couvre l'équipement. */
    public function visiblePar(User $u): bool
    {
        if (! $u->peut('maintenance')) {
            return false;
        }
        $ids = $u->perimetre('maintenance');

        return $ids === null || in_array($this->tiers?->commercial_id, $ids, true) || in_array($this->contrat?->technicien_id, $ids, true);
    }
}
