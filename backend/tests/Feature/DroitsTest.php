<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\Departement;
use App\Models\Opportunite;
use App\Models\Projet;
use App\Models\Tiers;
use App\Models\User;
use App\Support\Permissions;
use Database\Seeders\ReferenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DroitsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        ReferenceSeeder::semer();
    }

    private function user(string $role, string $suffixe = ''): User
    {
        $u = User::create(['name' => ucfirst($role).' '.$suffixe, 'email' => "$role$suffixe@test.cd", 'password' => 'motdepasse1', 'role' => $role]);
        if (\App\Support\DeuxFacteurs::obligatoire($u)) {
            $u->forceFill(['deux_facteurs_secret' => encrypt('JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP'), 'deux_facteurs_actif_le' => now()])->save();
        }

        return $u->fresh();
    }

    public function test_valeurs_par_defaut_au_plus_juste(): void
    {
        $commercial = $this->user('commercial');
        $financier = $this->user('financier');
        $chef = $this->user('chef_projet');
        $secretaire = $this->user('secretariat');

        $this->assertSame('miens', $commercial->portee('prospects'));
        $this->assertFalse($commercial->peut('finances_projets'));
        $this->assertFalse($commercial->peut('couts_stock'));
        $this->assertFalse($financier->peut('prospects'));
        $this->assertFalse($chef->peut('prospects'));
        $this->assertSame('miens', $chef->portee('projets'));
        $this->assertFalse($secretaire->peut('projets'));
        $this->assertTrue($this->user('admin')->peut('admin'));

        // Le commercial ne voit que ses chiffres dans les rapports, et pas la charge de l'équipe
        $autre = $this->user('commercial', '2');
        $t1 = Tiers::create(['type' => 'client', 'nom' => 'Client Un', 'commercial_id' => $commercial->id]);
        $t2 = Tiers::create(['type' => 'client', 'nom' => 'Client Deux', 'commercial_id' => $autre->id]);
        Opportunite::create(['tiers_id' => $t1->id, 'commercial_id' => $commercial->id, 'titre' => 'Affaire Un', 'montant' => 100, 'devise' => 'USD', 'probabilite' => 50, 'etape' => 'Nouveau']);
        Opportunite::create(['tiers_id' => $t2->id, 'commercial_id' => $autre->id, 'titre' => 'Affaire Deux', 'montant' => 900, 'devise' => 'USD', 'probabilite' => 50, 'etape' => 'Nouveau']);
        $this->actingAs($commercial)->get('/prospects/rapports')->assertOk()->assertSee($commercial->name)->assertDontSee($autre->name);
        $this->get('/pipeline')->assertOk()->assertSee('Affaire Un')->assertDontSee('Affaire Deux');
        $this->get('/projets/charge')->assertForbidden();

        // Prix du stock invisibles pour le commercial
        Article::create(['reference' => 'ART-0001', 'nom' => 'Caméra', 'categorie' => 'Câblage', 'unite' => 'pièce', 'quantite' => 3, 'cmp' => 68.5]);
        $this->get('/stock')->assertOk()->assertSee('Caméra')->assertDontSee('68,50')->assertDontSee('Valeur du stock');
        $this->actingAs($financier)->get('/stock')->assertSee('68,50');
    }

    public function test_l_administrateur_modifie_la_matrice_et_cela_s_applique(): void
    {
        $admin = $this->user('admin');
        $commercial = $this->user('commercial');
        $autre = $this->user('commercial', '2');
        $financier = $this->user('financier');
        $equipe = Departement::create(['nom' => 'Commercial', 'responsable_id' => $commercial->id]);
        $autre->update(['departement_id' => $equipe->id]);
        $t2 = Tiers::create(['type' => 'client', 'nom' => 'Client Deux', 'commercial_id' => $autre->id]);

        $this->actingAs($commercial)->get("/prospects/{$t2->id}")->assertForbidden();

        $this->actingAs($admin)->withSession(['deux_facteurs_ok' => true])->get('/admin/droits')->assertOk()->assertSee('Budget et marge des projets');
        $matrice = Permissions::matrice();
        $matrice['commercial']['prospects'] = ['niveau' => 'ecriture', 'portee' => 'service'];
        $matrice['financier']['prospects'] = ['niveau' => 'lecture', 'portee' => 'tout'];
        $matrice['admin'] = ['prospects' => ['niveau' => 'aucun']]; // ignoré : le profil administrateur n'est pas modifiable
        $this->post('/admin/droits', ['droits' => $matrice])->assertRedirect()->assertSessionHas('ok');
        $this->get('/admin/journal')->assertSee('Modification des droits');
        $this->assertTrue($admin->fresh()->peut('prospects', 'w'));

        // Portée « son service » : le chef du service commercial voit les clients de son équipe
        Permissions::oublier();
        $this->actingAs($commercial)->get("/prospects/{$t2->id}")->assertOk();
        $this->get('/prospects')->assertSee('Client Deux');
        $this->post("/prospects/{$t2->id}/interactions", ['type' => 'Appel', 'date' => today()->toDateString(), 'compte_rendu' => 'Relais pendant le congé'])->assertRedirect();
        $this->actingAs($financier)->get('/prospects')->assertOk()->assertSee('Client Deux');
        $this->post("/prospects/{$t2->id}", ['type' => 'client', 'nom' => 'Modifié'])->assertForbidden(); // lecture seule

        // Les droits transmis au mobile suivent la matrice
        $this->assertSame('r', Permissions::droits('financier')['prospects']);

        // Retour aux valeurs par défaut
        $this->actingAs($admin)->post('/admin/droits/reinitialiser')->assertRedirect();
        Permissions::oublier();
        $this->assertFalse($financier->fresh()->peut('prospects'));
    }

    public function test_finances_des_projets_selon_le_droit(): void
    {
        $chef = $this->user('chef_projet');
        $commercial = $this->user('commercial');
        $client = Tiers::create(['type' => 'client', 'nom' => 'Hôtel', 'commercial_id' => $commercial->id]);
        $projet = Projet::create(['nom' => 'Wifi', 'tiers_id' => $client->id, 'chef_id' => $chef->id, 'statut' => 'En cours', 'devise' => 'USD', 'montant' => 5000]);
        $this->actingAs($chef)->get("/projets/{$projet->id}")->assertOk()->assertSee('Budget et dépenses réelles');
        $this->actingAs($commercial)->get("/projets/{$projet->id}")->assertOk()->assertDontSee('Budget et dépenses réelles');
        $this->assertNull($this->actingAs($commercial)->getJson("/api/projets/{$projet->id}", ['Authorization' => 'Bearer x'])->json('finances'));
    }
}
