<?php

namespace App\Models;

use App\Models\Concerns\JournaliseModifications;
use Illuminate\Database\Eloquent\Model;

/** Service du catalogue (désignation et prix), proposé dans les devis et factures. */
class Service extends Model
{
    use JournaliseModifications;

    protected $table = 'services';

    protected $guarded = [];

    public $timestamps = false;

    protected $casts = ['prix' => 'float'];
}
