<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Fil de la messagerie : le canal « Annonces » (tout le monde), une conversation privée à deux ou un groupe d'équipe. */
class Conversation extends Model
{
    protected $guarded = [];

    protected $casts = ['dernier_message_le' => 'datetime'];

    public const TYPES = ['annonces' => 'Annonces', 'prive' => 'Privé', 'groupe' => 'Groupe', 'client' => 'Client'];

    // --- Relations ---
    public function membres()
    {
        return $this->belongsToMany(User::class, 'conversation_membres')->withPivot('dernier_lu_id')->withTimestamps();
    }

    public function messages()
    {
        return $this->hasMany(Message::class);
    }

    /** Projet d'une conversation « client » (échanges avec le client). */
    public function projet()
    {
        return $this->belongsTo(Projet::class);
    }

    /** Échanges avec le client d'un projet : le client lit et écrit dans ce fil. */
    public function estClient(): bool
    {
        return $this->type === 'client';
    }

    public function auteur()
    {
        return $this->belongsTo(User::class, 'auteur_id');
    }

    /** Fil d'annonces de l'entreprise (seule la direction y écrit). */
    public function estAnnonces(): bool
    {
        return $this->type === 'annonces';
    }

    /** Nom affiché pour un utilisateur : le nom du groupe, ou celui de l'autre personne en privé. */
    public function titrePour(User $u): string
    {
        if ($this->type === 'annonces') {
            return 'Annonces';
        }
        if ($this->type === 'groupe') {
            return (string) $this->nom;
        }
        if ($this->type === 'client') {
            $client = $this->projet?->tiers?->nom;

            return ($client ? $client.' · ' : 'Client · ').($this->projet?->nom ?? $this->nom);
        }
        $autre = $this->membres->firstWhere('id', '!=', $u->id);

        return $autre?->name ?? 'Conversation privée';
    }

    /** L'autre personne d'une conversation privée. */
    public function interlocuteur(User $u): ?User
    {
        return $this->type === 'prive' ? $this->membres->firstWhere('id', '!=', $u->id) : null;
    }
}
