<?php

namespace Tests\Feature;

use App\Models\CleBiometrique;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Connexion mobile par empreinte digitale : activation, connexion, désactivation et révocation. */
class EmpreinteTest extends TestCase
{
    use RefreshDatabase;

    private function technicien(): User
    {
        return User::create(['name' => 'Tech', 'email' => 'tech@test.cd', 'password' => 'motdepasse1', 'role' => 'technicien']);
    }

    public function test_activer_puis_se_connecter_avec_l_empreinte(): void
    {
        $u = $this->technicien();
        // Activation : seulement une fois connecté normalement
        $this->postJson('/api/biometrie/activer')->assertUnauthorized();
        Sanctum::actingAs($u);
        $cle = $this->postJson('/api/biometrie/activer', ['appareil' => 'Samsung A15'])->assertCreated()->json('cle');
        $this->assertSame(64, strlen($cle));
        // Le serveur ne garde que l'empreinte de la clé
        $this->assertDatabaseMissing('cles_biometriques', ['empreinte' => $cle]);
        $this->assertDatabaseHas('cles_biometriques', ['empreinte' => hash('sha256', $cle), 'user_id' => $u->id]);

        $this->app['auth']->forgetGuards();
        $r = $this->postJson('/api/connexion/empreinte', ['cle' => $cle, 'appareil' => 'Mobile android'])->assertOk();
        $this->assertNotEmpty($r->json('token'));
        $this->assertSame($u->id, $r->json('utilisateur.id'));
        $this->assertDatabaseHas('journal', ['action' => 'Connexion mobile (empreinte)', 'entite_id' => $u->id]);

        // Une clé inventée ne mène nulle part
        $this->postJson('/api/connexion/empreinte', ['cle' => str_repeat('a', 64)])->assertStatus(422)->assertJsonPath('empreinte_invalide', true);
    }

    public function test_la_cle_ne_sert_plus_apres_desactivation_compte_coupe_ou_mot_de_passe_change(): void
    {
        $u = $this->technicien();
        Sanctum::actingAs($u);
        $id = $this->postJson('/api/biometrie/activer')->json('id');
        $autre = $this->postJson('/api/biometrie/activer')->json('id'); // second téléphone
        $this->postJson('/api/biometrie/desactiver', ['id' => $id])->assertOk();
        $this->assertSame([$autre], CleBiometrique::pluck('id')->all());
        $this->postJson('/api/biometrie/desactiver')->assertOk(); // tous les téléphones
        $this->assertSame(0, CleBiometrique::count());

        // Compte désactivé : refus, même avec une clé valide
        $cle = $this->postJson('/api/biometrie/activer')->json('cle');
        $u->update(['actif' => false]);
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/connexion/empreinte', ['cle' => $cle])->assertStatus(422);

        // Toute coupure des accès (mot de passe changé, compte désactivé par l'administrateur…) retire aussi les clés
        $u->update(['actif' => true]);
        $u->fresh()->revoquerAppareils();
        $this->postJson('/api/connexion/empreinte', ['cle' => $cle])->assertStatus(422);
    }

    public function test_un_profil_qui_doit_activer_la_double_authentification_ne_passe_pas_par_l_empreinte(): void
    {
        $directeur = User::create(['name' => 'Dir', 'email' => 'dir@test.cd', 'password' => 'motdepasse1', 'role' => 'direction']);
        $directeur->forceFill(['deux_facteurs_secret' => encrypt('JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP'), 'deux_facteurs_actif_le' => now()])->save();
        Sanctum::actingAs($directeur);
        $cle = $this->postJson('/api/biometrie/activer')->json('cle');
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/connexion/empreinte', ['cle' => $cle])->assertOk();

        // Double authentification réinitialisée (téléphone perdu) : l'empreinte ne suffit plus
        $directeur->forceFill(['deux_facteurs_secret' => null, 'deux_facteurs_actif_le' => null])->save();
        $this->postJson('/api/connexion/empreinte', ['cle' => $cle])->assertStatus(422);
    }
}
