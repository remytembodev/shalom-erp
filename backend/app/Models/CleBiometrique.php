<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Clé d'un téléphone autorisé à se connecter par empreinte digitale. La clé elle-même reste sur le téléphone,
 * dans le coffre protégé par la biométrie ; le serveur n'en garde que l'empreinte sha256.
 */
class CleBiometrique extends Model
{
    protected $table = 'cles_biometriques';

    protected $guarded = [];

    protected $casts = ['derniere_utilisation' => 'datetime'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /** Empreinte SHA-256 de la clé de l'appareil : seule l'empreinte est stockée, jamais la clé elle-même. */
    public static function empreinte(string $cle): string
    {
        return hash('sha256', $cle);
    }
}
