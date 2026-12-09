<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Sauvegarde;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class DeploiementTest extends TestCase
{
    use RefreshDatabase;

    public function test_les_adresses_de_deploiement_exigent_le_jeton(): void
    {
        // Sans jeton configuré, les adresses n'existent pas
        config(['app.deploy_token' => null]);
        $this->postJson('/api/deploiement')->assertNotFound();
        $this->postJson('/api/deploiement', [], ['X-Deploy-Token' => ''])->assertNotFound();

        config(['app.deploy_token' => 'un-jeton-de-test-assez-long-123']);
        $this->postJson('/api/deploiement')->assertNotFound();
        $this->postJson('/api/deploiement', [], ['X-Deploy-Token' => 'mauvais'])->assertNotFound();
        $this->getJson('/api/planificateur?jeton=mauvais')->assertNotFound();

        $this->postJson('/api/deploiement', [], ['X-Deploy-Token' => 'un-jeton-de-test-assez-long-123'])->assertOk()->assertJsonPath('ok', true);
        // Utilisable aussi depuis un navigateur, pour une installation manuelle
        // Le jeton ne passe plus dans l'adresse : la page demande la phrase, envoyée par formulaire
        $this->get('/api/deploiement?jeton=un-jeton-de-test-assez-long-123')->assertOk()->assertSee('ne se met plus dans l')->assertSee('type="password"', false);
        $this->post('/api/deploiement?jeton=un-jeton-de-test-assez-long-123')->assertNotFound();
        $this->post('/api/deploiement', ['jeton' => 'mauvais'])->assertNotFound();
        $this->post('/api/deploiement', ['jeton' => 'un-jeton-de-test-assez-long-123'])->assertOk()->assertSee('Mise à jour terminée');
        $this->assertDatabaseHas('categories', ['nom' => 'Loyer']);
        // Le récapitulatif part une seule fois par jour, au premier appel après 7 h
        $this->travelTo(today()->setTime(6, 30));
        $this->getJson('/api/planificateur?jeton=un-jeton-de-test-assez-long-123')->assertOk()->assertJsonPath('fait', []);
        $this->travelTo(today()->setTime(8, 5));
        $this->getJson('/api/planificateur?jeton=un-jeton-de-test-assez-long-123')->assertOk()->assertJsonPath('fait.0', 'récapitulatif quotidien');
        $this->getJson('/api/planificateur?jeton=un-jeton-de-test-assez-long-123')->assertOk()->assertJsonPath('fait', []);
        // Le rappel de l'après-midi part une seule fois, au premier appel après 14 h
        $this->travelTo(today()->setTime(14, 5));
        $this->getJson('/api/planificateur?jeton=un-jeton-de-test-assez-long-123')->assertOk()->assertJsonPath('fait', ["rappel de l'après-midi"]);
        $this->getJson('/api/planificateur?jeton=un-jeton-de-test-assez-long-123')->assertOk()->assertJsonPath('fait', []);
        $this->travelBack();

        // Un jeton trop court est refusé même s'il correspond
        config(['app.deploy_token' => 'court']);
        $this->postJson('/api/deploiement', [], ['X-Deploy-Token' => 'court'])->assertNotFound();
    }

    public function test_sauvegardes_creation_telechargement_et_conservation(): void
    {
        File::deleteDirectory(Sauvegarde::dossier());
        $admin = User::create(['name' => 'Admin', 'email' => 'admin@test.cd', 'password' => 'motdepasse1', 'role' => 'admin']);
        $admin->forceFill(['deux_facteurs_secret' => encrypt('JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP'), 'deux_facteurs_actif_le' => now()])->save();
        File::ensureDirectoryExists(storage_path('app/private/documents'));
        file_put_contents(storage_path('app/private/documents/essai-test.jpg'), 'photo');

        // Sauvegarde complète depuis l'administration : base + pièces jointes + mode d'emploi
        $this->actingAs($admin)->post('/admin/sauvegardes', ['complete' => 1])->assertSessionHasNoErrors();
        $archive = Sauvegarde::liste()->first();
        $this->assertSame('complete', $archive['type']);
        $zip = new \ZipArchive;
        $zip->open(Sauvegarde::dossier().'/'.$archive['nom']);
        $this->assertNotFalse($zip->locateName('base.sql'));
        $this->assertNotFalse($zip->locateName('fichiers/documents/essai-test.jpg'));
        $this->assertNotFalse($zip->locateName('LISEZMOI.txt'));
        $this->assertFalse(collect(range(0, $zip->numFiles - 1))->contains(fn ($i) => str_contains($zip->getNameIndex($i), 'sauvegardes/')));
        $zip->close();
        $this->get('/admin/sauvegardes')->assertOk()->assertSee('Base et pièces jointes');
        $this->get('/admin/sauvegardes/'.$archive['nom'])->assertOk()->assertDownload($archive['nom']);
        $this->assertDatabaseHas('journal', ['action' => "Téléchargement d'une sauvegarde", 'detail' => $archive['nom']]);

        // Noms contrôlés strictement ; réservé à l'administrateur
        $this->get('/admin/sauvegardes/..%2F..%2F.env')->assertNotFound();
        $this->get('/admin/sauvegardes/sauvegarde-x.zip')->assertNotFound();
        $chef = User::create(['name' => 'Chef', 'email' => 'chef@test.cd', 'password' => 'motdepasse1', 'role' => 'chef_projet']);
        $this->actingAs($chef)->get('/admin/sauvegardes')->assertForbidden();
        $this->get('/admin/sauvegardes/'.$archive['nom'])->assertForbidden();

        // Conservation : 14 sauvegardes de la base au plus, même créées dans la même seconde
        foreach (range(1, 16) as $i) {
            Sauvegarde::creer();
        }
        $this->assertCount(14, Sauvegarde::liste()->where('type', 'base'));
        $this->assertCount(1, Sauvegarde::liste()->where('type', 'complete'));

        @unlink(storage_path('app/private/documents/essai-test.jpg'));
        File::deleteDirectory(Sauvegarde::dossier());
    }
}
