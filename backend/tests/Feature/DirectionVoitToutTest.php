<?php

namespace Tests\Feature;

use App\Models\Courrier;
use App\Models\Projet;
use App\Models\Tache;
use App\Models\Tiers;
use App\Models\User;
use App\Support\Confidentialite;
use App\Support\Permissions;
use Database\Seeders\ReferenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * La direction voit tout ce qui se passe dans l'entreprise : courriers confiés à d'autres (confidentiels compris),
 * prospects des commerciaux, projets des chefs de projet, tâches de chacun — même si l'administrateur a restreint ses droits.
 * Seul son droit de modifier se règle.
 */
class DirectionVoitToutTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        ReferenceSeeder::semer();
        Permissions::oublier();
    }

    private function compte(string $role, string $email): User
    {
        $u = User::create(['name' => ucfirst($role), 'email' => $email, 'password' => 'motdepasse1', 'role' => $role]);
        $u->forceFill(['deux_facteurs_secret' => encrypt('JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP'), 'deux_facteurs_actif_le' => now(),
            'confidentialite_version' => Confidentialite::VERSION, 'confidentialite_acceptee_le' => now()])->save();

        return $u->fresh();
    }

    public function test_la_direction_voit_tout_meme_restreinte_par_l_administrateur(): void
    {
        // L'administrateur a tout restreint pour la direction : aucun accès, ou seulement « ses dossiers »
        $restreint = [];
        foreach (Permissions::MODULES as $module => [, , $type, $avecPortee]) {
            $restreint['direction'][$module] = ['niveau' => 'aucun', 'portee' => 'miens'];
        }
        $restreint['direction']['prospects'] = ['niveau' => 'ecriture', 'portee' => 'miens'];
        Permissions::enregistrer($restreint);

        $dir = $this->compte('direction', 'dir@test.cd');
        $commercial = $this->compte('commercial', 'com@test.cd');
        $chef = $this->compte('chef_projet', 'chef@test.cd');
        $tech = $this->compte('technicien', 'tech@test.cd');
        $secretaire = $this->compte('secretariat', 'sec@test.cd');

        $client = Tiers::create(['type' => 'client', 'nom' => 'Client du commercial', 'commercial_id' => $commercial->id]);
        $projet = Projet::create(['nom' => 'Chantier du chef', 'tiers_id' => $client->id, 'chef_id' => $chef->id, 'statut' => 'En cours']);
        $tache = Tache::create(['projet_id' => $projet->id, 'titre' => 'Câblage confié au technicien', 'responsable_id' => $tech->id, 'statut' => 'À faire']);
        $courrier = Courrier::create(['numero' => 'CE-2026-0001', 'sens' => 'entrant', 'date' => today(), 'correspondant' => 'Ministère', 'objet' => 'Lettre confidentielle',
            'type' => 'Lettre', 'priorite' => 'Normale', 'statut' => 'À traiter', 'confidentiel' => true, 'user_id' => $secretaire->id, 'affecte_a' => $chef->id]);

        // Lecture au moins, sur tous les dossiers ; le droit de modifier reste celui choisi
        $this->assertTrue($dir->peut('courrier'));
        $this->assertTrue($dir->peut('tresorerie'));
        $this->assertTrue($dir->peut('calendrier_equipe'));
        $this->assertFalse($dir->peut('projets', 'w'));
        $this->assertTrue($dir->peut('prospects', 'w'));
        $this->assertSame('tout', $dir->portee('prospects'));
        $this->assertNull($dir->perimetre('projets'));
        // Les autorisations d'agir (faire une demande, valider une dépense) restent réglables
        $this->assertFalse($dir->peut('valider'));

        $this->assertTrue($client->visiblePar($dir));
        $this->assertTrue($projet->visiblePar($dir));
        $this->assertFalse($projet->modifiablePar($dir));
        $this->assertTrue($tache->visiblePar($dir));
        $this->assertTrue($courrier->visiblePar($dir));
        $this->assertSame([$courrier->id], Courrier::visibles($dir)->pluck('id')->all());

        // Sur le web
        $this->actingAs($dir)->get("/prospects/{$client->id}")->assertOk()->assertSee('Client du commercial');
        $this->get("/projets/{$projet->id}")->assertOk()->assertSee('Câblage confié au technicien');
        $this->get("/taches/{$tache->id}")->assertOk();
        $this->get("/courriers/{$courrier->id}")->assertOk()->assertSee('Lettre confidentielle');
        $this->get('/courriers')->assertOk()->assertSee('CE-2026-0001');

        // Sur le mobile : les droits envoyés au téléphone sont les mêmes
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($dir);
        $droits = $this->getJson('/api/moi')->assertOk()->json('utilisateur.droits');
        foreach (Permissions::MODULES as $module => $x) {
            if (Permissions::verrouille('direction', $module)) {
                $this->assertArrayHasKey($module, $droits, "La direction doit voir le module $module");
            }
        }

        // Les autres profils gardent leurs limites : le commercial ne voit pas le courrier confidentiel confié au chef
        $this->assertFalse($courrier->visiblePar($commercial));
    }

    public function test_l_ecran_des_droits_verrouille_la_visibilite_de_la_direction(): void
    {
        $admin = $this->compte('admin', 'admin@test.cd');
        $this->actingAs($admin)->get('/admin/droits')->assertOk()->assertSee('La Direction voit toujours tout');
        // Tentative de couper l'accès : ignorée pour la direction, appliquée aux autres profils
        $this->post('/admin/droits', ['droits' => ['direction' => ['courrier' => ['niveau' => 'aucun']], 'commercial' => ['courrier' => ['niveau' => 'aucun']]]])->assertRedirect();
        Permissions::oublier();
        $this->assertSame('r', Permissions::droit('direction', 'courrier'));
        $this->assertNull(Permissions::droit('commercial', 'courrier'));
    }
}
