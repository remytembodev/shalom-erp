<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    public const ROLES = [
        'direction' => 'Direction', 'commercial' => 'Commercial', 'financier' => 'Caissier / Financier',
        'chef_projet' => 'Chef de projet', 'secretariat' => 'Secrétariat', 'admin' => 'Administrateur',
    ];

    /** Droits par profil : r = lecture, rw = lecture et écriture, true = autorisé. */
    public const DROITS = [
        'direction' => ['prospects' => 'rw', 'tresorerie' => 'r', 'projets' => 'rw', 'demandes' => true, 'valider' => true, 'courrier' => 'rw', 'stock' => 'rw'],
        'commercial' => ['prospects' => 'rw', 'projets' => 'r', 'courrier' => 'r', 'stock' => 'r'],
        'financier' => ['prospects' => 'r', 'tresorerie' => 'rw', 'projets' => 'r', 'demandes' => true, 'courrier' => 'r', 'stock' => 'rw'],
        'chef_projet' => ['prospects' => 'r', 'projets' => 'rw', 'demandes' => true, 'courrier' => 'r', 'stock' => 'rw'],
        'secretariat' => ['prospects' => 'r', 'demandes' => true, 'courrier' => 'rw'],
        'admin' => ['prospects' => 'rw', 'tresorerie' => 'rw', 'projets' => 'rw', 'demandes' => true, 'valider' => true, 'admin' => true, 'courrier' => 'rw', 'stock' => 'rw'],
    ];

    protected $guarded = [];

    protected $attributes = ['actif' => true, 'notifications_email' => true];

    protected $hidden = ['password', 'remember_token', 'deux_facteurs_secret', 'deux_facteurs_secours'];

    protected function casts(): array
    {
        return ['password' => 'hashed', 'actif' => 'boolean', 'verrou_jusqua' => 'datetime', 'deux_facteurs_actif_le' => 'datetime', 'notifications_email' => 'boolean', 'notifications_whatsapp' => 'boolean'];
    }

    public function peut(string $module, string $niveau = 'r'): bool
    {
        $d = self::DROITS[$this->role][$module] ?? null;

        return $d !== null && ($d === true || $niveau === 'r' || $d === 'rw');
    }

    public function departement()
    {
        return $this->belongsTo(Departement::class);
    }

    public function libelleRole(): string
    {
        return self::ROLES[$this->role] ?? $this->role;
    }
}
