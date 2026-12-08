<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Action datée du programme de prospection : une visite, un appel, un rendez-vous… à faire tel jour. */
class ActionProspection extends Model
{
    protected $table = 'prospection_actions';

    protected $guarded = [];

    public const TYPES = ['Visite', 'Appel', 'Rendez-vous', 'Démarchage terrain', 'Relance', 'Événement'];

    public const STATUTS = ['Prévue', 'Faite', 'Annulée'];

    /** Type d'échange noté sur la fiche du prospect quand l'action est faite. */
    public const ECHANGE = ['Visite' => 'Visite', 'Appel' => 'Appel', 'Rendez-vous' => 'Réunion', 'Démarchage terrain' => 'Visite', 'Relance' => 'Appel', 'Événement' => 'Réunion'];

    protected $casts = ['date' => 'date', 'fait_le' => 'datetime', 'reports' => 'integer'];

    // --- Relations ---
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function auteur()
    {
        return $this->belongsTo(User::class, 'auteur_id');
    }

    public function tiers()
    {
        return $this->belongsTo(Tiers::class);
    }

    /** Prévue et sa date est passée. */
    public function enRetard(): bool
    {
        return $this->statut === 'Prévue' && $this->date->lt(today());
    }

    /** Ce qui est visé : le prospect enregistré, sinon la cible libre (entreprise, quartier…). */
    public function libelleCible(): string
    {
        return $this->tiers?->nom ?? ($this->cible ?: '');
    }

    /** « 09:30 · Visite · Hôtel Bel Horizon », pour les listes et les rappels. */
    public function resume(): string
    {
        return trim(($this->heure ? $this->heure.' · ' : '').$this->type.($this->libelleCible() !== '' ? ' · '.$this->libelleCible() : ''));
    }
}
