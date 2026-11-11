<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Charge extends Model
{
    protected $table = 'charges';

    protected $guarded = [];

    public $timestamps = false;

    protected $casts = ['montant' => 'float', 'actif' => 'boolean'];
}
