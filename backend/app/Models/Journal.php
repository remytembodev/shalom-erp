<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Ligne du journal des actions sensibles (écrite par App\Support\Erp::journal, jamais modifiée). */
class Journal extends Model
{
    protected $table = 'journal';

    protected $guarded = [];

    public $timestamps = false;

    protected $casts = ['created_at' => 'datetime'];

    // --- Relations ---
    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
