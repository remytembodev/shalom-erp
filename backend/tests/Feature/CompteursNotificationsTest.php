<?php

namespace Tests\Feature;

use App\Models\Avis;
use App\Models\User;
use App\Support\Messagerie;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Pastilles de la cloche et de la messagerie : elles reviennent à 0 une fois la liste ouverte ou le message lu. */
class CompteursNotificationsTest extends TestCase
{
    use RefreshDatabase;

    private function compte(string $role, string $n = ''): User
    {
        $u = User::create(['name' => "Compte $role$n", 'email' => "$role$n@test.cd", 'password' => 'motdepasse1', 'role' => $role]);
        $u->forceFill(['deux_facteurs_secret' => encrypt('JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP'), 'deux_facteurs_actif_le' => now()])->save();

        return $u;
    }

    public function test_la_cloche_du_telephone_revient_a_zero_une_fois_la_liste_ouverte(): void
    {
        $u = $this->compte('commercial');
        Avis::create(['user_id' => $u->id, 'titre' => 'Nouvelle tâche : relancer le client', 'lien' => '/taches/1']);
        Sanctum::actingAs($u);

        $this->getJson('/api/compteurs')->assertOk()->assertJson(['notifications' => 1]);
        $this->getJson('/api/notifications')->assertOk()->assertJsonFragment(['titre' => 'Nouvelle tâche : relancer le client', 'nouvelle' => true]);

        $this->postJson('/api/notifications/vues')->assertOk();
        $this->getJson('/api/compteurs')->assertJson(['notifications' => 0]);
        // Toujours dans la liste (pas encore ouverte), mais plus comptée comme nouvelle
        $this->getJson('/api/notifications')->assertJsonFragment(['titre' => 'Nouvelle tâche : relancer le client', 'nouvelle' => false]);

        // Une nouvelle notification fait repartir le compteur
        Avis::create(['user_id' => $u->id, 'titre' => 'Nouveau courrier à traiter', 'lien' => '/courriers/2']);
        $this->getJson('/api/compteurs')->assertJson(['notifications' => 1]);
    }

    public function test_le_compteur_des_messages_revient_a_zero_apres_lecture(): void
    {
        $dir = $this->compte('direction');
        $com = $this->compte('commercial');
        $c = Messagerie::prive($dir, $com);
        Messagerie::envoyer($dir, $c, ['texte' => 'Bonjour, point à 15 h ?']);

        Sanctum::actingAs($com);
        $this->getJson('/api/compteurs')->assertJson(['messages' => 1, 'notifications' => 1]);

        $this->getJson('/api/messagerie/'.$c->id)->assertOk();   // conversation ouverte : lue
        $this->getJson('/api/compteurs')->assertJson(['messages' => 0, 'notifications' => 0]);
    }

    public function test_la_cloche_du_site_ne_compte_que_les_nouvelles(): void
    {
        $u = $this->compte('commercial');
        Avis::create(['user_id' => $u->id, 'titre' => 'Nouvelle tâche : relancer le client', 'lien' => '/taches/1']);

        $this->actingAs($u)->get('/')->assertOk()->assertSee('<span class="compteur">1</span>', false)->assertSee('notif nouvelle', false);
        $this->postJson('/notifications/vues')->assertOk();
        $this->get('/')->assertOk()->assertDontSee('<span class="compteur">', false)->assertSee('Nouvelle tâche : relancer le client');
    }
}
