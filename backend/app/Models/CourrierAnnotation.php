<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Étape du circuit d'un courrier : annotation de la hiérarchie, imputation à une personne ou transfert à un service.
 */
class CourrierAnnotation extends Model
{
    /** Mentions d'annotation habituelles de la hiérarchie. */
    public const MENTIONS = ['Pour attribution', 'Pour suite à donner', 'Pour avis', 'Pour information', 'Me voir', 'Me rendre compte', 'Urgent', 'Classer'];

    protected $guarded = [];

    // --- Relations ---
    public function auteur()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function departement()
    {
        return $this->belongsTo(Departement::class);
    }

    /** Personne à qui le courrier est imputé par cette annotation. */
    public function destinataire()
    {
        return $this->belongsTo(User::class, 'affecte_a');
    }
}
