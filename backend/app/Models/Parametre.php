<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Paramètre de l'entreprise (clé / valeur), lu par App\Support\Erp::param. */
class Parametre extends Model
{
    protected $table = 'parametres';

    protected $guarded = [];

    protected $primaryKey = 'cle';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;
}
