<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Réception de marchandise sur un bon de commande (bon de livraison du fournisseur). */
class Reception extends Model
{
    protected $guarded = [];

    protected $casts = ['date' => 'date'];

    public function commande()
    {
        return $this->belongsTo(BonCommande::class, 'bon_commande_id');
    }

    public function lignes()
    {
        return $this->hasMany(ReceptionLigne::class);
    }

    public function auteur()
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
