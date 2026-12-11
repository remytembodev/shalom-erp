<?php

namespace App\Models;

use App\Mail\MessageErp;
use App\Models\Concerns\JournaliseModifications;
use App\Support\Erp;
use App\Support\Notifier;
use App\Support\Permissions;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\HasApiTokens;

/**
 * Utilisateur : profil (role), service, double authentification, préférences de notification. Les droits sont lus dans App\Support\Permissions.
 */
class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;
    use JournaliseModifications;

    public const ROLES = [
        'direction' => 'Direction', 'commercial' => 'Commercial', 'financier' => 'Caissier / Financier',
        'chef_projet' => 'Chef de projet', 'technicien' => 'Technicien', 'secretariat' => 'Secrétariat', 'admin' => 'Administrateur',
    ];

    /** Droits par défaut : voir App\Support\Permissions (modifiables par l'administrateur). */
    public const DROITS = Permissions::DEFAUTS;

    protected $guarded = [];

    protected $attributes = ['actif' => true, 'notifications_email' => true, 'notifications_push' => true];

    protected $hidden = ['password', 'remember_token', 'deux_facteurs_secret', 'deux_facteurs_secours'];

    /** Conversions de colonnes (mot de passe haché, dates, booléens). */
    protected function casts(): array
    {
        return ['password' => 'hashed', 'actif' => 'boolean', 'verrou_jusqua' => 'datetime', 'deux_facteurs_actif_le' => 'datetime', 'confidentialite_acceptee_le' => 'datetime', 'notifications_email' => 'boolean', 'notifications_whatsapp' => 'boolean', 'notifications_push' => 'boolean', 'notifications_vues' => 'array'];
    }

    /** Vrai si le profil a le droit demandé : peut('stock') pour lire, peut('stock', 'w') pour modifier. */
    /** Coupe l'accès de tous ses téléphones : jetons de session et clés de connexion par empreinte. */
    public function revoquerAppareils(): void
    {
        $this->tokens()->delete();
        CleBiometrique::where('user_id', $this->id)->delete();
    }

    /**
     * Après un changement de mot de passe : les autres appareils sont déconnectés (sauf le jeton gardé, celui du
     * téléphone qui fait la modification), les clés d'empreinte et les notifications des téléphones sont retirées
     * (le téléphone encore connecté se réinscrit aussitôt), et un e-mail prévient le titulaire du compte.
     */
    public function apresChangementMotDePasse(?int $jetonGarde = null): void
    {
        $this->tokens()->when($jetonGarde, fn ($q) => $q->whereKeyNot($jetonGarde))->delete();
        CleBiometrique::where('user_id', $this->id)->delete();
        DB::table('appareils_push')->where('user_id', $this->id)->where('type', 'expo')->delete();
        Notifier::envoyer($this->email, new MessageErp('Mot de passe modifié',
            "Bonjour {$this->name}, le mot de passe de votre compte ".Erp::APPLICATION.' a été modifié le '.now()->format('d/m/Y à H:i')
            .". Vos autres appareils ont été déconnectés. Si ce n'est pas vous, prévenez immédiatement l'administrateur."));
    }

    /** Administrateur : seul à pouvoir corriger après coup (annulations, retours en arrière, suppressions). */
    public function estAdmin(): bool
    {
        return $this->role === 'admin' && $this->actif;
    }

    /** Droit sur un module selon la matrice des rôles (App\Support\Permissions) : niveau 'r' = lecture, 'w' = écriture. */
    public function peut(string $module, string $niveau = 'r'): bool
    {
        $d = Permissions::droit($this->role, $module);

        return $d !== null && ($d === true || $niveau === 'r' || $d === 'rw');
    }

    /** Portée d'un module pour ce profil : miens, service ou tout. */
    public function portee(string $module): string
    {
        return Permissions::portee($this->role, $module);
    }

    /** Personnes dont l'utilisateur voit les dossiers (null = tout le monde). */
    public function perimetre(string $module): ?array
    {
        return Permissions::perimetre($this, $module);
    }

    // --- Relations ---
    public function departement()
    {
        return $this->belongsTo(Departement::class);
    }

    /** Nom lisible du profil. */
    public function libelleRole(): string
    {
        return self::ROLES[$this->role] ?? $this->role;
    }
}
