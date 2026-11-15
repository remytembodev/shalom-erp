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
        'chef_projet' => 'Chef de projet', 'technicien' => 'Technicien', 'secretariat' => 'Secrétariat', 'admin' => 'Administrateur',
    ];

    /** Droits par défaut : voir App\Support\Permissions (modifiables par l'administrateur). */
    public const DROITS = \App\Support\Permissions::DEFAUTS;


    protected $guarded = [];

    protected $attributes = ['actif' => true, 'notifications_email' => true];

    protected $hidden = ['password', 'remember_token', 'deux_facteurs_secret', 'deux_facteurs_secours'];

    protected function casts(): array
    {
        return ['password' => 'hashed', 'actif' => 'boolean', 'verrou_jusqua' => 'datetime', 'deux_facteurs_actif_le' => 'datetime', 'notifications_email' => 'boolean', 'notifications_whatsapp' => 'boolean'];
    }

    public function peut(string $module, string $niveau = 'r'): bool
    {
        $d = \App\Support\Permissions::droit($this->role, $module);

        return $d !== null && ($d === true || $niveau === 'r' || $d === 'rw');
    }

    /** Portée d'un module pour ce profil : miens, service ou tout. */
    public function portee(string $module): string
    {
        return \App\Support\Permissions::portee($this->role, $module);
    }

    /** Personnes dont l'utilisateur voit les dossiers (null = tout le monde). */
    public function perimetre(string $module): ?array
    {
        return \App\Support\Permissions::perimetre($this, $module);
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
