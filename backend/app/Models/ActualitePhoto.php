<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Photo d'une actualité de chantier (disque privé). */
class ActualitePhoto extends Model
{
    protected $table = 'actualite_photos';

    protected $guarded = [];

    public $timestamps = false;

    public function actualite()
    {
        return $this->belongsTo(Actualite::class);
    }
}
