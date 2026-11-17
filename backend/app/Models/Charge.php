<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Charge récurrente mensuelle (loyer, salaires…) utilisée par le prévisionnel. */
class Charge extends Model
{
    protected $table = 'charges';

    protected $guarded = [];

    public $timestamps = false;

    protected $casts = ['montant' => 'float', 'actif' => 'boolean'];
}
