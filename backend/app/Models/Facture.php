<?php

namespace App\Models;

use App\Models\Concerns\JournaliseModifications;
use Illuminate\Database\Eloquent\Model;

/**
 * Facture client : lignes, paiements (opérations de trésorerie) et avoirs.
 * Le montant encaissé et le montant des avoirs sont stockés sur la facture et recalculés à chaque paiement,
 * remboursement, annulation d'écriture ou avoir (Facture::recalculer) : statut, reste et retards se lisent
 * sans requête et se filtrent en SQL (scopeStatut, scopeAEncaisser).
 */
class Facture extends Model
{
    use JournaliseModifications;

    protected $table = 'factures';

    protected $guarded = [];

    protected $casts = ['date' => 'date', 'echeance' => 'date', 'total' => 'float', 'montant_paye' => 'float', 'montant_avoirs' => 'float', 'taxe_pct' => 'float',
        'annulee' => 'boolean', 'periode_debut' => 'date', 'periode_fin' => 'date'];

    public const STATUTS = ['Impayée', 'Partielle', 'Payée', 'Soldée par avoir', 'Annulée'];

    /** Tolérance d'arrondi sur les montants. */
    private const EPS = 0.005;

    /** Reste à encaisser calculé en SQL, mêmes règles que reste(). */
    private const RESTE_SQL = '(total - montant_avoirs - montant_paye)';

    // --- Relations ---
    public function lignes()
    {
        return $this->hasMany(FactureLigne::class);
    }

    public function tiers()
    {
        return $this->belongsTo(Tiers::class);
    }

    public function projet()
    {
        return $this->belongsTo(Projet::class);
    }

    /** Encaissements valides (hors opérations annulées) ; un remboursement au client y figure en négatif. */
    public function paiements()
    {
        return $this->hasMany(Operation::class)->where('annulee', false)->whereNull('annule_de');
    }

    /** Avoirs émis sur la facture (y compris annulés, pour l'historique). */
    public function avoirs()
    {
        return $this->hasMany(Avoir::class)->orderBy('id');
    }

    /** Recalcule et enregistre le montant encaissé et le montant des avoirs (appelé à chaque paiement ou avoir). */
    public function recalculer(): void
    {
        $this->forceFill([
            'montant_paye' => round((float) $this->paiements()->sum('montant_facture'), 2),
            'montant_avoirs' => round((float) $this->avoirs()->where('annule', false)->sum('montant'), 2),
        ])->saveQuietly();
    }

    /** Montant dû après avoirs. */
    public function net(): float
    {
        return round($this->total - $this->montant_avoirs, 2);
    }

    /** Montant déjà encaissé, net des remboursements, dans la devise de la facture. */
    public function paye(): float
    {
        return round((float) $this->montant_paye, 2);
    }

    /** Reste à encaisser (0 pour une facture annulée). */
    public function reste(): float
    {
        return $this->annulee ? 0.0 : max(round($this->net() - $this->paye(), 2), 0);
    }

    /** Encaissé au-delà du montant dû (après un avoir sur une facture déjà payée) : à rembourser au client. */
    public function tropPercu(): float
    {
        return max(round($this->paye() - ($this->annulee ? 0 : $this->net()), 2), 0);
    }

    /** Statut : Annulée, Payée, Soldée par avoir, Partielle ou Impayée. */
    public function statut(): string
    {
        if ($this->annulee) {
            return 'Annulée';
        }
        if ($this->reste() <= self::EPS) {
            return $this->paye() > self::EPS ? 'Payée' : 'Soldée par avoir';
        }

        return $this->paye() > self::EPS ? 'Partielle' : 'Impayée';
    }

    /** Reste à payer et échéance dépassée. */
    public function enRetard(): bool
    {
        return $this->reste() > self::EPS && $this->echeance->lt(today());
    }

    // --- Filtres SQL (mêmes règles que statut() et reste()) ---

    /** Factures dont il reste quelque chose à encaisser. */
    public function scopeAEncaisser($q)
    {
        return $q->where('annulee', false)->whereRaw(self::RESTE_SQL.' > '.self::EPS);
    }

    /**
     * Filtre par statut, ou « En retard ».
     * La tolérance est écrite dans la requête et non passée en paramètre : SQLite compare un paramètre
     * texte comme une chaîne, et « 300 > '0.005' » y serait faux.
     */
    public function scopeAuStatut($q, ?string $statut)
    {
        $solde = self::RESTE_SQL.' <= '.self::EPS;
        $paye = 'montant_paye > '.self::EPS;

        return match ($statut) {
            'Annulée' => $q->where('annulee', true),
            'Impayée' => $q->aEncaisser()->whereRaw("NOT ($paye)"),
            'Partielle' => $q->aEncaisser()->whereRaw($paye),
            'Payée' => $q->where('annulee', false)->whereRaw($solde)->whereRaw($paye),
            'Soldée par avoir' => $q->where('annulee', false)->whereRaw($solde)->whereRaw("NOT ($paye)"),
            'En retard' => $q->aEncaisser()->whereDate('echeance', '<', today()),
            default => $q,
        };
    }
}
