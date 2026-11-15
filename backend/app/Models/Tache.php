<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Tache extends Model
{
    protected $table = 'taches';

    protected $guarded = [];

    public const STATUTS = ['À faire', 'En cours', 'Terminé'];

    public const PRIORITES = ['Basse', 'Normale', 'Haute'];

    protected $casts = ['echeance' => 'date', 'debut' => 'date'];

    public function projet()
    {
        return $this->belongsTo(Projet::class);
    }

    public function phase()
    {
        return $this->belongsTo(Phase::class);
    }

    public function responsable()
    {
        return $this->belongsTo(User::class, 'responsable_id');
    }

    public function precedente()
    {
        return $this->belongsTo(Tache::class, 'depend_de');
    }

    public function commentaires()
    {
        return $this->hasMany(Commentaire::class)->orderBy('id');
    }

    public function photos()
    {
        return $this->hasMany(Document::class)->orderByDesc('id');
    }

    /** Visible par qui voit le projet, et toujours par la personne à qui elle est confiée (technicien sans accès aux projets). */
    public function visiblePar(User $u): bool
    {
        return $this->responsable_id === $u->id || $this->projet->visiblePar($u);
    }

    /** Changer l'état, saisir du temps, ajouter des photos : le responsable de la tâche ou qui peut modifier le projet. */
    public function saisissablePar(User $u): bool
    {
        return $this->responsable_id === $u->id || $this->projet->modifiablePar($u);
    }

    public function temps()
    {
        return $this->hasMany(Temps::class)->orderByDesc('date')->orderByDesc('id');
    }

    /** Bloquée tant que la tâche dont elle dépend n'est pas terminée. */
    public function bloquee(): bool
    {
        return $this->statut !== 'Terminé' && $this->precedente && $this->precedente->statut !== 'Terminé';
    }

    public function enRetard(): bool
    {
        return $this->statut !== 'Terminé' && $this->echeance && $this->echeance->lt(today());
    }
}
