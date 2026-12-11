<?php

namespace App\Models;

use App\Models\Concerns\JournaliseModifications;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Courrier reçu (CE-…) ou envoyé (CS-…) : numéro de registre, circuit d'annotations, réponses liées.
 * Règles de visibilité : visiblePar, traitablePar, annotablePar, reaffectablePar ; le confidentiel est réservé à la direction.
 */
class Courrier extends Model
{
    use JournaliseModifications;

    public const TYPES = ['Lettre', 'Facture', 'Devis', 'Bon de commande', "Appel d'offres", 'Contrat', 'Courrier officiel', 'Réclamation', 'Invitation', 'Autre'];

    public const MODES = ['Main propre', 'Coursier', 'Poste / DHL', 'E-mail', 'WhatsApp'];

    public const PRIORITES = ['Normale', 'Urgente'];

    public const STATUTS = [
        'entrant' => ['À traiter', 'En cours', 'Traité', 'Classé'],
        'sortant' => ['À envoyer', 'Envoyé', 'Classé'],
    ];

    /** Au-delà de ce nombre de jours après l'envoi, un accusé de réception non revenu est rappelé (cloche et récapitulatif du matin). */
    public const JOURS_RELANCE_ACCUSE = 15;

    /** Profils qui voient aussi les courriers confidentiels. */
    public const VOIENT_CONFIDENTIEL = ['direction', 'admin'];

    protected $guarded = [];

    protected $casts = ['date' => 'date', 'date_document' => 'date', 'echeance' => 'date', 'traite_le' => 'date', 'confidentiel' => 'boolean',
        'envoye_le' => 'date', 'accuse_requis' => 'boolean', 'accuse_le' => 'date'];

    // --- Relations ---
    public function tiers()
    {
        return $this->belongsTo(Tiers::class);
    }

    /** Personne à qui le courrier est confié (colonne affecte_a). */
    public function responsable()
    {
        return $this->belongsTo(User::class, 'affecte_a');
    }

    /** Personne qui a enregistré le courrier. */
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

    /** Courrier auquel celui-ci répond (colonne reponse_a). */
    public function origine()
    {
        return $this->belongsTo(Courrier::class, 'reponse_a');
    }

    /** Courriers qui répondent à celui-ci. */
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

    /** Nom affiché du correspondant : la fiche liée, sinon le nom saisi. */
    public function nomCorrespondant(): string
    {
        return $this->tiers?->nom ?? $this->correspondant ?? '—';
    }

    /** Vrai tant qu'un courrier reçu n'est pas traité, ou qu'un courrier sortant n'est pas envoyé. */
    public function enAttente(): bool
    {
        return $this->sens === 'entrant' ? in_array($this->statut, ['À traiter', 'En cours'], true) : $this->statut === 'À envoyer';
    }

    /** Courrier sortant parti (envoyé ou classé après envoi). */
    public function estParti(): bool
    {
        return $this->sens === 'sortant' && $this->statut !== 'À envoyer';
    }

    /** Accusé de réception demandé, courrier parti, et le destinataire ne l'a pas encore confirmé. */
    public function accuseAttendu(): bool
    {
        return $this->accuse_requis && $this->estParti() && ! $this->accuse_le;
    }

    /** Situation de l'accusé de réception, en clair (null pour un courrier reçu ou sans accusé demandé). */
    public function etatAccuse(): ?string
    {
        if ($this->sens !== 'sortant' || (! $this->accuse_requis && ! $this->accuse_le)) {
            return null;
        }
        if ($this->accuse_le) {
            return 'Reçu par le destinataire le '.jour($this->accuse_le).($this->accuse_par ? ' ('.$this->accuse_par.')' : '');
        }

        return $this->estParti() ? 'Accusé de réception attendu' : "Accusé de réception à demander à l'envoi";
    }

    /** Restreint une requête aux courriers partis dont l'accusé de réception n'est pas encore revenu. */
    public static function scopeAccusesAttendus($q)
    {
        return $q->where('sens', 'sortant')->where('accuse_requis', true)->whereNull('accuse_le')->where('statut', '!=', 'À envoyer');
    }

    /**
     * Accusés de réception à relancer pour cette personne : courrier parti depuis au moins JOURS_RELANCE_ACCUSE jours
     * sans confirmation du destinataire. Le secrétariat (droit d'écriture sur le registre) suit tout le registre ;
     * les autres, les courriers qu'ils ont enregistrés ou qui leur sont confiés. Les plus anciens d'abord.
     */
    public static function accusesARelancer(User $u)
    {
        $limite = today()->subDays(self::JOURS_RELANCE_ACCUSE)->toDateString();

        return static::visibles($u)->accusesAttendus()
            ->where(fn ($q) => $q->where('envoye_le', '<=', $limite)->orWhere(fn ($w) => $w->whereNull('envoye_le')->where('date', '<=', $limite)))
            ->when(! $u->peut('courrier', 'w'), fn ($q) => $q->where(fn ($w) => $w->where('user_id', $u->id)->orWhere('affecte_a', $u->id)))
            ->orderByRaw('coalesce(envoye_le, date)');
    }

    /** Jours écoulés depuis le départ du courrier. */
    public function joursDepuisEnvoi(): int
    {
        return (int) ($this->envoye_le ?? $this->date)->diffInDays(today());
    }

    /** En attente et échéance dépassée. */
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

    /** Qui voit ce courrier : son auteur, la personne à qui il est confié, le chef du service ; confidentiel : direction et admin seulement ; sinon les membres du service, ou tout le registre avec le droit en écriture. */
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
