<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Relance extends Model
{
    protected $table = 'relances';

    protected $guarded = [];

    protected $casts = ['echeance' => 'date', 'fait' => 'boolean'];

    public function tiers()
    {
        return $this->belongsTo(Tiers::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function enRetard(): bool
    {
        return ! $this->fait && $this->echeance->lt(today());
    }
}
