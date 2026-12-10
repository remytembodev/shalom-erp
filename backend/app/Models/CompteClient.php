<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

/**
 * Compte d'un contact client pour l'espace client (web et application).
 * Table et connexion séparées de celles du personnel : un client ne peut jamais ouvrir un écran interne.
 * Il ne voit que les projets de son client (tiers) marqués visibles.
 */
class CompteClient extends Authenticatable
{
    use HasApiTokens, Notifiable;

    protected $table = 'comptes_clients';

    protected $guarded = [];

    protected $hidden = ['password', 'remember_token', 'jeton'];

    protected $attributes = ['actif' => true, 'notifications_email' => true, 'notifications_push' => true];

    protected function casts(): array
    {
        return ['password' => 'hashed', 'actif' => 'boolean', 'verrou_jusqua' => 'datetime', 'jeton_expire' => 'datetime', 'active_le' => 'datetime',
            'derniere_connexion' => 'datetime', 'confidentialite_acceptee_le' => 'datetime', 'notifications_email' => 'boolean', 'notifications_push' => 'boolean'];
    }

    public function tiers()
    {
        return $this->belongsTo(Tiers::class);
    }

    /** « Invité » (lien pas encore utilisé), « Actif » ou « Désactivé ». */
    public function etat(): string
    {
        return ! $this->actif ? 'Désactivé' : ($this->active_le ? 'Actif' : 'Invité');
    }

    /** Projets que ce compte peut suivre : ceux de son client, visibles, non annulés. */
    public function projets()
    {
        return Projet::where('tiers_id', $this->tiers_id)->where('visible_client', true)->where('statut', '!=', 'Annulé');
    }

    /** Un client ne voit que les projets de son entreprise, rendus visibles par l'équipe, non annulés, et seulement si son accès est actif. */
    public function voitProjet(Projet $p): bool
    {
        return $this->actif && $p->tiers_id === $this->tiers_id && $p->visible_client && $p->statut !== 'Annulé';
    }
}
