<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Pièce jointe d'un projet, d'une tâche (photo d'intervention) ou d'une fiche client ; fichier sur le disque privé.
 */
class Document extends Model
{
    protected $table = 'documents';

    protected $guarded = [];

    protected $casts = ['visible_client' => 'boolean'];

    // --- Relations ---
    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
