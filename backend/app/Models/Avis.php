<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Notification reçue par un utilisateur : affichée sous la cloche jusqu'à ce qu'il l'ouvre. */
class Avis extends Model
{
    protected $table = 'avis';

    protected $guarded = [];

    protected $casts = ['lu_le' => 'datetime'];

    /** Durée pendant laquelle un avis non lu reste affiché, puis est supprimé. */
    public const CONSERVATION_JOURS = 60;

    public function auteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'auteur_id');
    }
}
