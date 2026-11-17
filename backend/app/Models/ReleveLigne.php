<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Ligne d'un relevé bancaire importé, à rapprocher d'une opération. */
class ReleveLigne extends Model
{
    protected $table = 'releve_lignes';

    protected $guarded = [];

    protected $casts = ['date' => 'date', 'montant' => 'float'];

    // --- Relations ---
    public function operation()
    {
        return $this->belongsTo(Operation::class);
    }
}
