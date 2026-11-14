<?php

namespace Tests\Feature;

use App\Models\Demande;
use App\Models\Tiers;
use App\Models\User;
use App\Support\Notifications;
use Database\Seeders\ReferenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RefonteTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        ReferenceSeeder::semer();
    }

    private function user(string $role): User
    {
        $u = User::create(['name' => ucfirst($role).' Test', 'email' => "$role@test.cd", 'password' => 'motdepasse1', 'role' => $role]);
        if (\App\Support\DeuxFacteurs::obligatoire($u)) {
            $u->forceFill(['deux_facteurs_secret' => encrypt('JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP'), 'deux_facteurs_actif_le' => now()])->save();
        }

        return $u->fresh();
    }

    public function test_cloche_et_vue_a_relancer(): void
    {
        $commercial = $this->user('commercial');
        $retard = Tiers::create(['type' => 'prospect', 'nom' => 'Clinique Retard', 'commercial_id' => $commercial->id]);
        $retard->relances()->create(['libelle' => 'Rappeler pour le devis', 'echeance' => today()->subDays(2), 'user_id' => $commercial->id]);
        Tiers::create(['type' => 'prospect', 'nom' => 'Boutique Calme', 'commercial_id' => $commercial->id]);

        $notifs = Notifications::pour($commercial);
        $this->assertCount(1, $notifs);
        $this->assertSame('Relances', $notifs[0]['groupe']);

        $this->actingAs($commercial)->get('/prospects')->assertOk()->assertSee('À relancer')->assertSee('Rappeler pour le devis · Clinique Retard')
            ->assertSee('data-href="/prospects/'.$retard->id.'"', false);
        $this->get('/prospects?a_relancer=1')->assertSee('Clinique Retard')->assertDontSee('Boutique Calme');
        $this->get('/prospects/'.$retard->id)->assertOk()->assertSee('Prochaine action')->assertSee('id="noter-echange"', false);
    }

    public function test_formulaire_refuse_rouvre_son_panneau(): void
    {
        $commercial = $this->user('commercial');
        $t = Tiers::create(['type' => 'prospect', 'nom' => 'Hôtel Test', 'commercial_id' => $commercial->id]);
        $this->actingAs($commercial)->from('/prospects/'.$t->id)
            ->post('/prospects/'.$t->id.'/interactions', ['_panneau' => 'noter-echange', 'type' => 'Appel', 'date' => today()->toDateString()])
            ->assertRedirect('/prospects/'.$t->id);
        $this->get('/prospects/'.$t->id)->assertSee('id="noter-echange" class="panneau " aria-labelledby="noter-echange-titre"  data-ouvert', false);
    }

    public function test_tresorerie_chiffres_cles_graphique_et_validation_en_attente(): void
    {
        $direction = $this->user('direction');
        $chef = $this->user('chef_projet');
        Demande::create(['date' => today(), 'demandeur_id' => $chef->id, 'montant' => 720, 'devise' => 'USD', 'motif' => 'Location échafaudage', 'statut' => 'En attente']);

        $this->assertSame('À valider', Notifications::pour($direction)[0]['groupe']);
        $this->assertSame([], Notifications::pour($chef));

        $this->actingAs($this->user('financier'))->get('/tresorerie')->assertOk()
            ->assertSee('Trésorerie totale')->assertSee('6 derniers mois')->assertSee('role="img"', false)->assertSee('id="nouvelle-operation"', false)
            ->assertSee('>25<', false)->assertSee('>100<', false); // échelle lisible même sans mouvement
    }

    public function test_comptes_demo_sans_double_authentification_seulement_en_local(): void
    {
        $admin = User::create(['name' => 'Admin Démo', 'email' => 'admin@demo.local', 'password' => 'Demo-2026!', 'role' => 'admin']);
        $vrai = User::create(['name' => 'Vrai Admin', 'email' => 'admin@shalom.cd', 'password' => 'Demo-2026!', 'role' => 'admin']);
        $this->assertTrue(\App\Support\DeuxFacteurs::obligatoire($admin)); // environnement de test : comme en ligne

        $this->app['env'] = 'local';
        $this->assertFalse(\App\Support\DeuxFacteurs::obligatoire($admin));
        $this->assertTrue(\App\Support\DeuxFacteurs::obligatoire($vrai));
        $this->actingAs($admin)->get('/admin')->assertOk();

        $this->app['env'] = 'production';
        $this->assertTrue(\App\Support\DeuxFacteurs::obligatoire($admin));
    }
}
