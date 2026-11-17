<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Service du catalogue (désignation et prix), proposé dans les devis et factures. */
class Service extends Model
{
    protected $table = 'services';

    protected $guarded = [];

    public $timestamps = false;

    protected $casts = ['prix' => 'float'];
}
