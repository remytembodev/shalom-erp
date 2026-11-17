<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Prochaine action à faire auprès d'un client ou prospect. */
class Relance extends Model
{
    protected $table = 'relances';

    protected $guarded = [];

    protected $casts = ['echeance' => 'date', 'fait' => 'boolean'];

    // --- Relations ---
    public function tiers()
    {
        return $this->belongsTo(Tiers::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /** Non faite et échéance dépassée. */
    public function enRetard(): bool
    {
        return ! $this->fait && $this->echeance->lt(today());
    }
}
