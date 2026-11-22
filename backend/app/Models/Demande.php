<?php

namespace App\Models;

use App\Models\Concerns\JournaliseModifications;
use App\Support\Caisse;
use App\Support\Erp;
use Illuminate\Database\Eloquent\Model;

/**
 * Demande de dépense : en attente, approuvée, rejetée puis décaissée. Les règles de séparation des tâches sont dans refusValidation et refusDecaissement.
 */
class Demande extends Model
{
    use JournaliseModifications;

    protected $table = 'demandes';

    protected $guarded = [];

    protected $casts = ['date' => 'date', 'montant' => 'float'];

    // --- Relations ---
    public function demandeur()
    {
        return $this->belongsTo(User::class, 'demandeur_id');
    }

    /** Personne qui a approuvé ou rejeté la demande. */
    public function valideur()
    {
        return $this->belongsTo(User::class, 'valideur_id');
    }

    public function projet()
    {
        return $this->belongsTo(Projet::class);
    }

    public function categorie()
    {
        return $this->belongsTo(Categorie::class);
    }

    /** Sortie de trésorerie créée au décaissement. */
    public function operation()
    {
        return $this->belongsTo(Operation::class);
    }

    /*
     | Séparation des tâches : celui qui demande une dépense ne la valide pas et ne la décaisse pas.
     */

    /** Sous le seuil, la demande est approuvée d'office — sauf pour une personne qui tient la caisse, dont toute demande doit être validée. */
    public static function approuveeDoffice(User $demandeur, float $montant, string $devise): bool
    {
        return ! Caisse::depasseSeuil($montant, $devise) && ! $demandeur->peut('tresorerie', 'w');
    }

    /** Raison pour laquelle l'utilisateur ne peut pas valider cette demande, ou null s'il le peut. */
    public function refusValidation(User $u): ?string
    {
        if ($this->statut !== 'En attente') {
            return 'Cette demande a déjà été traitée.';
        }
        if (! $u->peut('valider')) {
            return "Vous n'avez pas le droit de valider les dépenses.";
        }
        if ($this->demandeur_id === $u->id) {
            return 'Vous ne pouvez pas valider votre propre demande : un autre valideur doit le faire.';
        }

        return null;
    }

    /** Raison pour laquelle l'utilisateur ne peut pas décaisser cette demande, ou null s'il le peut. */
    public function refusDecaissement(User $u): ?string
    {
        if ($this->statut !== 'Approuvée') {
            return 'Seule une demande approuvée peut être décaissée.';
        }
        if (! $u->peut('tresorerie', 'w')) {
            return "Vous n'avez pas le droit de décaisser.";
        }
        if ($this->demandeur_id === $u->id) {
            // Exception réglable (entreprise à un seul caissier) : sa demande doit alors avoir été approuvée par quelqu'un d'autre
            $tolere = Erp::param('caissier_decaisse_sa_demande') === '1' && $this->valideur_id && $this->valideur_id !== $u->id;
            if (! $tolere) {
                return 'Vous ne pouvez pas décaisser votre propre demande : une autre personne habilitée doit le faire.';
            }
        }
        if ($this->valideur_id === $u->id && $this->demandeur_id !== $u->id && Erp::param('valideur_peut_decaisser') !== '1') {
            return 'Vous avez approuvé cette demande : le décaissement doit être fait par une autre personne.';
        }

        return null;
    }
}
