<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class Courrier extends Model
{
    public const TYPES = ['Lettre', 'Facture', 'Bon de commande', "Appel d'offres", 'Contrat', 'Courrier officiel', 'Réclamation', 'Invitation', 'Autre'];

    public const MODES = ['Main propre', 'Coursier', 'Poste / DHL', 'E-mail', 'WhatsApp'];

    public const PRIORITES = ['Normale', 'Urgente'];

    public const STATUTS = [
        'entrant' => ['À traiter', 'En cours', 'Traité', 'Classé'],
        'sortant' => ['À envoyer', 'Envoyé', 'Classé'],
    ];

    /** Profils qui voient aussi les courriers confidentiels. */
    public const VOIENT_CONFIDENTIEL = ['direction', 'admin'];

    protected $guarded = [];

    protected $casts = ['date' => 'date', 'date_document' => 'date', 'echeance' => 'date', 'traite_le' => 'date', 'confidentiel' => 'boolean'];

    public function tiers()
    {
        return $this->belongsTo(Tiers::class);
    }

    public function responsable()
    {
        return $this->belongsTo(User::class, 'affecte_a');
    }

    public function auteur()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function projet()
    {
        return $this->belongsTo(Projet::class);
    }

    public function origine()
    {
        return $this->belongsTo(Courrier::class, 'reponse_a');
    }

    public function reponses()
    {
        return $this->hasMany(Courrier::class, 'reponse_a');
    }

    /** Numéro suivant pour le sens et l'année : CE-2026-0001 (entrant), CS-2026-0001 (sortant). */
    public static function prochainNumero(string $sens, int $annee): string
    {
        $prefixe = ($sens === 'entrant' ? 'CE' : 'CS').'-'.$annee.'-';
        $dernier = DB::table('courriers')->where('numero', 'like', $prefixe.'%')->orderByDesc('numero')->lockForUpdate()->value('numero');

        return $prefixe.str_pad((string) ((int) substr((string) $dernier, -4) + 1), 4, '0', STR_PAD_LEFT);
    }

    public function nomCorrespondant(): string
    {
        return $this->tiers?->nom ?? $this->correspondant ?? '—';
    }

    public function enAttente(): bool
    {
        return $this->sens === 'entrant' ? in_array($this->statut, ['À traiter', 'En cours'], true) : $this->statut === 'À envoyer';
    }

    public function enRetard(): bool
    {
        return $this->enAttente() && $this->echeance && $this->echeance->lt(today());
    }

    public function visiblePar(User $u): bool
    {
        if (! $u->peut('courrier')) {
            return false;
        }
        $concerne = $this->affecte_a === $u->id || $this->user_id === $u->id;
        if ($this->confidentiel) {
            return $concerne || in_array($u->role, self::VOIENT_CONFIDENTIEL, true);
        }

        return $u->peut('courrier', 'w') || $concerne;
    }

    /** Le responsable désigné peut faire avancer son courrier même sans droit d'écriture général. */
    public function traitablePar(User $u): bool
    {
        return $this->visiblePar($u) && ($u->peut('courrier', 'w') || $this->affecte_a === $u->id);
    }

    /** Restreint une requête aux courriers que l'utilisateur peut voir. */
    public static function visibles(User $u)
    {
        return static::query()->where(function ($q) use ($u) {
            $concerne = fn ($w) => $w->where('affecte_a', $u->id)->orWhere('user_id', $u->id);
            if (in_array($u->role, self::VOIENT_CONFIDENTIEL, true)) {
                $u->peut('courrier', 'w') ? $q->whereRaw('1 = 1') : $q->where($concerne);
            } elseif ($u->peut('courrier', 'w')) {
                $q->where('confidentiel', false)->orWhere($concerne);
            } else {
                $q->where($concerne);
            }
        });
    }
}
