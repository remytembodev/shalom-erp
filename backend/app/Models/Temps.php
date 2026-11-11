<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Temps extends Model
{
    protected $table = 'temps';

    protected $guarded = [];

    protected $casts = ['date' => 'date', 'heures' => 'float'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function tache()
    {
        return $this->belongsTo(Tache::class);
    }
}
