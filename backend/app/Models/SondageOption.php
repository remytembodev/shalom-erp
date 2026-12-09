<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Une réponse proposée dans un sondage. */
class SondageOption extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    public function votes()
    {
        return $this->hasMany(SondageVote::class, 'option_id');
    }
}
