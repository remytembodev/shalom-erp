<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Confidentialite;
use Database\Seeders\ReferenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Politique de confidentialité : lecture publique, acceptation obligatoire et tracée, sur le web et le mobile. */
class ConfidentialiteTest extends TestCase
{
    use RefreshDatabase;

    private function nouveau(?string $version = null): User
    {
        ReferenceSeeder::semer();
        $u = User::create(['name' => 'Tech', 'email' => 'tech@test.cd', 'password' => 'motdepasse1', 'role' => 'technicien']);
        $u->forceFill(['confidentialite_version' => $version, 'confidentialite_acceptee_le' => $version ? now()->subYear() : null])->save();

        return $u->fresh();
    }

    public function test_acceptation_obligatoire_sur_le_web(): void
    {
        $u = $this->nouveau();
        // Lisible sans être connecté, depuis la page de connexion
        $this->get('/confidentialite')->assertOk()->assertSee('Responsable du traitement')->assertSee('Obligation de confidentialité')->assertDontSee('Accepter et continuer');

        // Tant qu'elle n'est pas acceptée : tout renvoie vers l'acceptation, sauf la déconnexion
        $this->actingAs($u)->get('/mes-taches')->assertRedirect('/confidentialite/accepter');
        $this->get('/calendrier')->assertRedirect('/confidentialite/accepter');
        $this->get('/confidentialite/accepter')->assertOk()->assertSee('Accepter et continuer')->assertSee('Refuser et se déconnecter');
        // La case doit être cochée
        $this->post('/confidentialite/accepter', [])->assertSessionHasErrors('lu');
        $this->post('/confidentialite/accepter', ['lu' => 1])->assertRedirect();
        $this->assertTrue(Confidentialite::acceptee($u->fresh()));
        $this->assertDatabaseHas('journal', ['action' => 'Acceptation de la politique de confidentialité', 'entite_id' => $u->id]);
        $this->get('/mes-taches')->assertOk();
        $this->get('/confidentialite/accepter')->assertRedirect('/');
    }

    public function test_pas_de_boucle_entre_double_authentification_et_confidentialite(): void
    {
        // Administrateur sans double authentification ni politique acceptée : il accepte d'abord, puis active la 2FA
        ReferenceSeeder::semer();
        $admin = User::create(['name' => 'Admin', 'email' => 'admin@test.cd', 'password' => 'motdepasse1', 'role' => 'admin']);
        $admin->forceFill(['confidentialite_version' => null, 'confidentialite_acceptee_le' => null])->save();
        $this->actingAs($admin->fresh())->get('/')->assertRedirect('/confidentialite/accepter');
        $this->get('/confidentialite/accepter')->assertOk()->assertSee('Accepter et continuer');
        $this->post('/confidentialite/accepter', ['lu' => 1])->assertRedirect();
        $this->get('/')->assertRedirect('/securite');
        $this->get('/securite')->assertOk();
    }

    public function test_une_nouvelle_version_doit_etre_acceptee_a_nouveau(): void
    {
        $u = $this->nouveau('2000-01');
        $this->actingAs($u)->get('/mes-taches')->assertRedirect('/confidentialite/accepter');
    }

    public function test_acceptation_obligatoire_sur_le_mobile(): void
    {
        $u = $this->nouveau();
        Sanctum::actingAs($u);
        // Le profil indique qu'il faut accepter ; les autres adresses sont bloquées avec un code dédié
        $this->getJson('/api/moi')->assertOk()->assertJsonPath('utilisateur.confidentialite', false);
        $this->getJson('/api/mes-taches')->assertForbidden()->assertJsonPath('code', 'confidentialite_requise');
        $texte = $this->getJson('/api/confidentialite')->assertOk()->assertJsonPath('version', Confidentialite::VERSION)->json();
        $this->assertSame("1. Objet et champ d'application", $texte['sections'][0]['titre']);
        $this->assertStringContainsString('confidentialité', $texte['engagement']);
        // Accepter une version périmée est refusé (le texte a changé entre-temps)
        $this->postJson('/api/confidentialite/accepter', ['version' => '2000-01'])->assertStatus(422);
        $this->postJson('/api/confidentialite/accepter', ['version' => Confidentialite::VERSION])->assertOk();
        $this->getJson('/api/mes-taches')->assertOk();
        $this->getJson('/api/moi')->assertJsonPath('utilisateur.confidentialite', true);
        $this->assertDatabaseHas('journal', ['action' => 'Acceptation de la politique de confidentialité', 'detail' => 'Version '.Confidentialite::VERSION.' · mobile']);
    }
}
