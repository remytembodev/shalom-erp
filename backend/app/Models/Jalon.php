<?php

namespace App\Models;

use App\Models\Concerns\JournaliseModifications;
use Illuminate\Database\Eloquent\Model;

/** Jalon de facturation d'un projet : une fois atteint, il peut être facturé. */
class Jalon extends Model
{
    use JournaliseModifications;

    protected $table = 'jalons';

    protected $guarded = [];

    public $timestamps = false;

    protected $casts = ['echeance' => 'date', 'montant' => 'float', 'atteint' => 'boolean'];

    // --- Relations ---
    public function projet()
    {
        return $this->belongsTo(Projet::class);
    }

    public function facture()
    {
        return $this->belongsTo(Facture::class);
    }
}
