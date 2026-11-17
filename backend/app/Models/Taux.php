<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Taux de change du jour (1 USD en CDF). */
class Taux extends Model
{
    protected $table = 'taux';

    protected $guarded = [];

    protected $primaryKey = 'date';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;
}
