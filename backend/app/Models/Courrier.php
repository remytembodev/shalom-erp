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

    public function departement()
    {
        return $this->belongsTo(Departement::class);
    }

    public function annotations()
    {
        return $this->hasMany(CourrierAnnotation::class)->orderBy('id');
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

    /** Chef du service qui détient actuellement le courrier. */
    public function chefDuService(User $u): bool
    {
        return $this->departement_id !== null && Departement::whereKey($this->departement_id)->where('responsable_id', $u->id)->exists();
    }

    /** La hiérarchie annote : direction, administrateur, ou chef du service qui détient le courrier. */
    public function annotablePar(User $u): bool
    {
        return $this->visiblePar($u) && (in_array($u->role, self::VOIENT_CONFIDENTIEL, true) || $this->chefDuService($u));
    }

    /** Réaffecter : la hiérarchie, et le secrétariat qui oriente le courrier à son arrivée. */
    public function reaffectablePar(User $u): bool
    {
        return $this->annotablePar($u) || ($this->visiblePar($u) && $u->peut('courrier', 'w'));
    }

    public function visiblePar(User $u): bool
    {
        if (! $u->peut('courrier')) {
            return false;
        }
        if ($this->affecte_a === $u->id || $this->user_id === $u->id || $this->chefDuService($u)) {
            return true;
        }
        if ($this->confidentiel) {
            return in_array($u->role, self::VOIENT_CONFIDENTIEL, true);
        }

        return $u->peut('courrier', 'w') || ($this->departement_id !== null && $this->departement_id === $u->departement_id);
    }

    /** Faire avancer le courrier : droit d'écriture, responsable désigné, chef du service ou membre du service. */
    public function traitablePar(User $u): bool
    {
        return $this->visiblePar($u) && ($u->peut('courrier', 'w') || $this->affecte_a === $u->id || $this->chefDuService($u)
            || (! $this->confidentiel && $this->departement_id !== null && $this->departement_id === $u->departement_id));
    }

    /** Restreint une requête aux courriers que l'utilisateur peut voir (même règle que visiblePar). */
    public static function visibles(User $u)
    {
        $servicesDiriges = Departement::where('responsable_id', $u->id)->pluck('id')->all();

        return static::query()->where(function ($q) use ($u, $servicesDiriges) {
            if (! $u->peut('courrier')) {
                $q->whereRaw('1 = 0');

                return;
            }
            $q->where('affecte_a', $u->id)->orWhere('user_id', $u->id);
            if ($servicesDiriges) {
                $q->orWhereIn('departement_id', $servicesDiriges);
            }
            if (in_array($u->role, self::VOIENT_CONFIDENTIEL, true)) {
                $q->orWhereRaw('1 = 1');
            } elseif ($u->peut('courrier', 'w')) {
                $q->orWhere('confidentiel', false);
            } elseif ($u->departement_id) {
                $q->orWhere(fn ($w) => $w->where('confidentiel', false)->where('departement_id', $u->departement_id));
            }
        });
    }

    /** Inscrit une étape dans le circuit du courrier. */
    public function tracer(string $type, ?User $auteur, array $d = []): CourrierAnnotation
    {
        return $this->annotations()->create(['type' => $type, 'user_id' => $auteur?->id] + $d);
    }
}
