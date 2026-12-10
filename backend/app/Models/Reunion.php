<?php

namespace App\Models;

use App\Support\Messagerie;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;

/**
 * Réunion en ligne : audio et partage d'écran (pas de caméra). Visible par son organisateur et ses invités seulement.
 * La salle s'ouvre 15 minutes avant l'heure prévue et reste ouverte jusqu'à ce que l'organisateur la termine
 * (au plus tard 12 heures après la fin prévue).
 */
class Reunion extends Model
{
    protected $table = 'reunions';

    protected $fillable = ['titre', 'description', 'organisateur_id', 'debut', 'duree', 'salle'];

    /** Minutes d'avance pendant lesquelles on peut déjà entrer dans la salle. */
    public const AVANCE = 15;

    /** Heures après la fin prévue au-delà desquelles une réunion oubliée est considérée comme terminée. */
    public const GRACE = 12;

    protected function casts(): array
    {
        return ['debut' => 'datetime', 'ouverte_le' => 'datetime', 'terminee_le' => 'datetime', 'annulee_le' => 'datetime', 'duree' => 'integer'];
    }

    public function organisateur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'organisateur_id');
    }

    /** Invités (l'organisateur n'y figure pas). */
    public function invites(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'reunion_user')->withPivot('rejoint_le')->orderBy('name');
    }

    /** Réunions où l'utilisateur est organisateur ou invité. */
    public function scopePour(Builder $q, User $u): Builder
    {
        return $q->where(fn ($w) => $w->where('organisateur_id', $u->id)
            ->orWhereExists(fn ($e) => $e->selectRaw('1')->from('reunion_user')->whereColumn('reunion_user.reunion_id', 'reunions.id')->where('reunion_user.user_id', $u->id)));
    }

    /** Nombre de réunions ouvertes en ce moment pour cette personne (pastille du menu). */
    public static function ouvertesPour(User $u): int
    {
        return static::pour($u)->whereNull('annulee_le')->whereNull('terminee_le')
            ->where('debut', '<=', now()->addMinutes(self::AVANCE))->where('debut', '>=', now()->subDays(2))
            ->get()->filter->ouverte()->count();
    }

    /** Heure de fin prévue (début + durée). */
    public function fin(): Carbon
    {
        return $this->debut->copy()->addMinutes($this->duree);
    }

    /** Organisateur ou invité de la réunion. */
    public function estInvite(User $u): bool
    {
        return $this->organisateur_id === $u->id || $this->invites()->whereKey($u->id)->exists();
    }

    /** Voir la réunion : organisateur et invités seulement (les échanges peuvent être confidentiels). */
    public function visiblePar(User $u): bool
    {
        return $u->actif && $this->estInvite($u);
    }

    /** Modifier, annuler, terminer, couper un micro : l'organisateur (ou l'administrateur). */
    public function geree(User $u): bool
    {
        return $u->actif && ($this->organisateur_id === $u->id || $u->estAdmin());
    }

    /** À venir, ouverte, terminée ou annulée. */
    public function statut(): string
    {
        if ($this->annulee_le) {
            return 'Annulée';
        }
        if ($this->terminee_le || now()->greaterThan($this->fin()->addHours(self::GRACE))) {
            return 'Terminée';
        }
        if ($this->ouverte_le || now()->greaterThanOrEqualTo($this->debut->copy()->subMinutes(self::AVANCE))) {
            return 'Ouverte';
        }

        return 'À venir';
    }

    /** La salle accepte des participants. */
    public function ouverte(): bool
    {
        return $this->statut() === 'Ouverte';
    }

    /** Libellé d'horaire : « lundi 14 décembre · 10:00 – 11:00 ». */
    public function horaire(): string
    {
        return Messagerie::jourLisible($this->debut).' · '.$this->debut->format('H:i').' – '.$this->fin()->format('H:i');
    }
}
