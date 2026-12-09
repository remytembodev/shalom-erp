<?php

namespace App\Models;

use App\Models\Concerns\JournaliseModifications;
use App\Support\Erp;
use Illuminate\Database\Eloquent\Model;

/**
 * Projet client : tâches, phases, jalons, budget, documents. Visibilité : visiblePar / modifiablePar (portée du droit « projets »).
 */
class Projet extends Model
{
    use JournaliseModifications;

    protected $table = 'projets';

    protected $guarded = [];

    public const STATUTS = ['En préparation', 'En cours', 'Suspendu', 'Terminé', 'Annulé'];

    public const POSTES = ['Main-d\'œuvre', 'Matériel', 'Transport', 'Sous-traitance', 'Divers'];

    protected $casts = ['debut' => 'date', 'fin' => 'date', 'montant' => 'float', 'visible_client' => 'boolean'];

    // --- Relations ---
    public function tiers()
    {
        return $this->belongsTo(Tiers::class);
    }

    /** Chef de projet. */
    public function chef()
    {
        return $this->belongsTo(User::class, 'chef_id');
    }

    public function phases()
    {
        return $this->hasMany(Phase::class);
    }

    public function taches()
    {
        return $this->hasMany(Tache::class);
    }

    public function jalons()
    {
        return $this->hasMany(Jalon::class)->orderBy('echeance');
    }

    public function budgets()
    {
        return $this->hasMany(Budget::class);
    }

    public function documents()
    {
        return $this->hasMany(Document::class);
    }

    /** Actualités de chantier publiées pour le client, les plus récentes d'abord. */
    public function actualites()
    {
        return $this->hasMany(Actualite::class)->latest('id');
    }

    /** Factures non annulées du projet. */
    public function factures()
    {
        return $this->hasMany(Facture::class)->where('annulee', false);
    }

    /** Opérations de trésorerie réelles du projet (hors annulations et transferts). */
    public function operations()
    {
        return $this->hasMany(Operation::class)->where('annulee', false)->whereNull('annule_de')->whereNull('transfert_id');
    }

    /**
     * Portée « ses dossiers » : les projets qu'on dirige, ceux où l'on a une tâche, et ceux de ses propres clients.
     * Portée « son service » : la même chose pour tous les membres du service.
     */
    public function visiblePar(User $u): bool
    {
        if (! $u->peut('projets')) {
            return false;
        }
        $ids = $u->perimetre('projets');
        if ($ids === null) {
            return true;
        }

        return in_array($this->chef_id, $ids, true)
            || ($this->tiers && in_array($this->tiers->commercial_id, $ids, true))
            || $this->taches()->whereIn('responsable_id', $ids)->exists();
    }

    /** Modifier le projet (planning, budget, jalons) : droit d'écriture et, hors portée « tout », être chef du projet ou du service. */
    public function modifiablePar(User $u): bool
    {
        if (! $u->peut('projets', 'w')) {
            return false;
        }
        $ids = $u->perimetre('projets');

        return $ids === null || in_array($this->chef_id, $ids, true);
    }

    /** Budget, coûts et marge : seulement si le profil y a droit et voit le projet. */
    public function financesVisiblesPar(User $u): bool
    {
        return $u->peut('finances_projets') && $this->visiblePar($u);
    }

    /** Somme d'opérations convertie dans la devise du projet. */
    private function somme(string $sens, ?string $poste = null): float
    {
        $q = $this->operations()->where('sens', $sens)->with('compte');
        if ($poste !== null) {
            $q->where('poste', $poste);
        }

        return round($q->get()->sum(fn ($o) => $o->compte->devise === $this->devise ? $o->montant : Erp::convertir($o->montant_usd, 'USD', $this->devise, $o->date->toDateString())), 2);
    }

    /** Dépenses du projet, dans sa devise (éventuellement pour un seul poste). */
    public function depenses(?string $poste = null): float
    {
        return $this->somme('sortie', $poste);
    }

    /** Factures fournisseur et charges du projet pas encore payées, dans sa devise (coûts engagés non décaissés). */
    public function aPayer(): float
    {
        return round(Dette::where('projet_id', $this->id)->where('payee', false)->get()
            ->sum(fn ($d) => Erp::convertir($d->montant, $d->devise, $this->devise)), 2);
    }

    /** Encaissements du projet, dans sa devise. */
    public function encaisse(): float
    {
        return $this->somme('entree');
    }

    /** Total facturé, dans la devise du projet. */
    public function facture(): float
    {
        return round($this->factures->sum(fn ($f) => Erp::convertir($f->total, $f->devise, $this->devise)), 2);
    }

    /** Somme des budgets par poste. */
    public function budgetTotal(): float
    {
        return round((float) $this->budgets->sum('montant'), 2);
    }

    /** Pourcentage de tâches terminées. */
    public function avancement(): int
    {
        $n = $this->taches->count();

        return $n ? (int) round(100 * $this->taches->where('statut', 'Terminé')->count() / $n) : 0;
    }

    /** null, 'alerte' (80 % du budget) ou 'depasse' (100 %). */
    public function alerteBudget(): ?string
    {
        $b = $this->budgetTotal();
        if ($b <= 0) {
            return null;
        }
        $r = $this->depenses() / $b;

        return $r >= 1 ? 'depasse' : ($r >= 0.8 ? 'alerte' : null);
    }
}
