<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ReleveLigne extends Model
{
    protected $table = 'releve_lignes';

    protected $guarded = [];

    protected $casts = ['date' => 'date', 'montant' => 'float'];

    public function operation()
    {
        return $this->belongsTo(Operation::class);
    }
}
