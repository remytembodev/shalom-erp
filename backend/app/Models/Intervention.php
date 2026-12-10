<?php

namespace App\Models;

use App\Models\Concerns\JournaliseModifications;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Intervention chez un client : visite préventive d'un contrat, ou dépannage signalé par le client.
 * Cycle : Nouvelle → Planifiée → En cours → Terminée (rapport, photos, bon signé par le client) ; ou Annulée.
 * Toujours accessible au technicien à qui elle est confiée, même sans le module Maintenance (comme les tâches).
 */
class Intervention extends Model
{
    use JournaliseModifications;

    protected $table = 'interventions';

    protected $guarded = [];

    public const TYPES = ['preventive' => 'Visite préventive', 'depannage' => 'Dépannage'];

    public const STATUTS = ['Nouvelle', 'Planifiée', 'En cours', 'Terminée', 'Annulée'];

    public const PRIORITES = ['Normale', 'Urgente'];

    /** Statuts où l'intervention reste à faire. */
    public const OUVERTES = ['Nouvelle', 'Planifiée', 'En cours'];

    protected $casts = ['date_prevue' => 'datetime', 'debut_le' => 'datetime', 'terminee_le' => 'datetime', 'signee_le' => 'datetime', 'couverte' => 'boolean'];

    public function tiers()
    {
        return $this->belongsTo(Tiers::class);
    }

    public function contrat()
    {
        return $this->belongsTo(ContratMaintenance::class, 'contrat_id');
    }

    public function equipement()
    {
        return $this->belongsTo(Equipement::class);
    }

    public function technicien()
    {
        return $this->belongsTo(User::class, 'technicien_id');
    }

    public function auteur()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function photos()
    {
        return $this->hasMany(Document::class)->orderByDesc('id');
    }

    public function facture()
    {
        return $this->hasOne(Facture::class)->where('annulee', false);
    }

    /** Libellé lisible du type (curative, préventive…). */
    public function libelleType(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }

    /** Intervention pas encore terminée ni annulée. */
    public function ouverte(): bool
    {
        return in_array($this->statut, self::OUVERTES, true);
    }

    /** En retard : encore ouverte alors que la date prévue est passée. */
    public function enRetard(): bool
    {
        return $this->ouverte() && $this->date_prevue !== null && $this->date_prevue->lt(now()->startOfDay());
    }

    /**
     * Heure limite d'arrivée promise par le contrat pour un dépannage couvert (délai d'intervention en heures,
     * compté depuis l'enregistrement de la panne) ; null s'il n'y a pas d'engagement.
     */
    public function echeanceDelai(): ?Carbon
    {
        $heures = $this->type === 'depannage' && $this->contrat_id ? (int) $this->contrat?->delai_intervention_heures : 0;

        return $heures > 0 ? $this->created_at->copy()->addHours($heures) : null;
    }

    /** Délai promis non tenu : technicien arrivé après l'heure limite, ou toujours pas sur place alors qu'elle est passée. */
    public function delaiDepasse(): bool
    {
        $limite = $this->echeanceDelai();
        if (! $limite || $this->statut === 'Annulée') {
            return false;
        }

        return ($this->debut_le ?? ($this->ouverte() ? now() : $this->terminee_le ?? now()))->gt($limite);
    }

    /** Facturable : terminée, ni sous contrat ni sous garantie, pas encore facturée. */
    public function facturable(): bool
    {
        return $this->statut === 'Terminée' && ! $this->couverte && ! $this->facture()->exists();
    }

    /** Interventions visibles : portée « tout », ou celles qui lui sont confiées / de ses clients ; toujours les siennes. */
    public static function visibles(User $u): Builder
    {
        if (! $u->peut('maintenance')) {
            return static::query()->where('technicien_id', $u->id);
        }
        $ids = $u->perimetre('maintenance');

        return static::query()->when($ids !== null, fn ($q) => $q->where(fn ($w) => $w->whereIn('technicien_id', $ids)
            ->orWhereHas('tiers', fn ($t) => $t->whereIn('commercial_id', $ids))));
    }

    /** Le technicien assigné la voit toujours ; sinon droit « maintenance » dans son périmètre (technicien ou commercial du client). */
    public function visiblePar(User $u): bool
    {
        if ($this->technicien_id === $u->id) {
            return true;
        }
        if (! $u->peut('maintenance')) {
            return false;
        }
        $ids = $u->perimetre('maintenance');

        return $ids === null || in_array($this->technicien_id, $ids, true) || in_array($this->tiers?->commercial_id, $ids, true);
    }

    /** Planifier, réaffecter, annuler : droit d'écriture sur la maintenance. */
    public function modifiablePar(User $u): bool
    {
        return $u->peut('maintenance', 'w') && $this->visiblePar($u);
    }

    /** Démarrer, rédiger le rapport, ajouter des photos, faire signer : le technicien confié, ou qui peut la modifier. */
    public function saisissablePar(User $u): bool
    {
        return $this->ouverte() && ($this->technicien_id === $u->id || $this->modifiablePar($u));
    }
}
