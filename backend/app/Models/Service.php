<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Service extends Model
{
    protected $table = 'services';

    protected $guarded = [];

    public $timestamps = false;

    protected $casts = ['prix' => 'float'];
}
