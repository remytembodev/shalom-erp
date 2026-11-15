<?php

namespace Tests\Feature;

use App\Models\Projet;
use App\Models\Tache;
use App\Models\Tiers;
use App\Models\User;
use Database\Seeders\ReferenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Le technicien ne voit que les tâches qui lui sont confiées : ni projets complets, ni montants, ni clients, ni stock. */
class TechnicienTest extends TestCase
{
    use RefreshDatabase;

    private User $tech;

    private User $chef;

    private Projet $projet;

    private Tache $sienne;

    private Tache $autre;

    protected function setUp(): void
    {
        parent::setUp();
        ReferenceSeeder::semer();
        Storage::fake();
        $this->tech = User::create(['name' => 'Tech Un', 'email' => 'tech@test.cd', 'password' => 'motdepasse1', 'role' => 'technicien']);
        $this->chef = User::create(['name' => 'Chef Un', 'email' => 'chef@test.cd', 'password' => 'motdepasse1', 'role' => 'chef_projet']);
        $client = Tiers::create(['type' => 'client', 'nom' => 'Hôtel Fleuve', 'adresse' => 'Avenue du Port 12', 'telephone' => '+243810009999']);
        $this->projet = Projet::create(['nom' => 'Vidéosurveillance hôtel', 'tiers_id' => $client->id, 'chef_id' => $this->chef->id, 'statut' => 'En cours', 'montant' => 18500, 'devise' => 'USD']);
        $avant = $this->projet->taches()->create(['titre' => 'Tirage des câbles', 'statut' => 'Terminé', 'responsable_id' => $this->chef->id]);
        $this->sienne = $this->projet->taches()->create(['titre' => 'Pose des caméras', 'echeance' => today(), 'responsable_id' => $this->tech->id, 'depend_de' => $avant->id]);
        $this->autre = $this->projet->taches()->create(['titre' => 'Réglage enregistreur', 'echeance' => today(), 'responsable_id' => $this->chef->id]);
    }

    public function test_le_technicien_n_a_acces_qu_a_ses_taches(): void
    {
        $this->actingAs($this->tech);
        // Modules fermés
        foreach (['/projets', "/projets/{$this->projet->id}", '/stock', '/prospects', '/tresorerie', '/courriers', '/projets/charge'] as $url) {
            $this->get($url)->assertForbidden();
        }
        // Sa tâche : ouverte, avec le lieu d'intervention, sans montant ni téléphone du client ni lien vers le projet
        $this->get('/mes-taches')->assertOk()->assertSee('Pose des caméras')->assertDontSee('Réglage enregistreur');
        $this->get("/taches/{$this->sienne->id}")->assertOk()->assertSee('Hôtel Fleuve')->assertSee('Avenue du Port 12')
            ->assertDontSee('18 500')->assertDontSee('+243810009999')->assertDontSee('href="/projets/'.$this->projet->id.'"', false);
        $this->get("/taches/{$this->autre->id}")->assertForbidden();
        $this->post("/taches/{$this->autre->id}", ['statut' => 'En cours'])->assertForbidden();
        $this->post("/taches/{$this->sienne->id}/details", ['titre' => 'Autre', 'priorite' => 'Normale'])->assertForbidden();

        // Il fait avancer sa tâche : état, temps, commentaire, photo
        $this->post("/taches/{$this->sienne->id}", ['statut' => 'En cours'])->assertSessionHasNoErrors();
        $this->post("/taches/{$this->sienne->id}/temps", ['date' => today()->toDateString(), 'heures' => '3'])->assertSessionHasNoErrors();
        $this->post("/taches/{$this->sienne->id}/commentaires", ['texte' => '4 caméras posées sur 6.'])->assertSessionHasNoErrors();
        $this->post("/taches/{$this->sienne->id}/photos", ['justificatif' => UploadedFile::fake()->image('pose.jpg'), 'legende' => 'Couloir 1er étage'])->assertSessionHasNoErrors();
        $this->post("/taches/{$this->sienne->id}/photos", ['justificatif' => UploadedFile::fake()->create('devis.pdf', 10, 'application/pdf')])->assertSessionHasErrors('justificatif');
        $photo = $this->sienne->photos()->firstOrFail();
        $this->assertSame($this->projet->id, $photo->projet_id);
        $this->get("/documents/{$photo->id}")->assertOk();
        $this->assertSame('En cours', $this->sienne->fresh()->statut);

        // Recherche : ses tâches, rien d'autre
        $this->get('/recherche?q=caméras')->assertOk()->assertSee('Pose des caméras');
        $this->get('/recherche?q=enregistreur')->assertOk()->assertDontSee('Réglage enregistreur');

        // Calendrier : sa tâche seulement
        $this->get('/calendrier')->assertOk()->assertSee('Pose des caméras')->assertDontSee('Réglage enregistreur');

        // Le chef de projet voit la photo dans son projet ; un autre technicien ne la voit pas
        $this->actingAs($this->chef)->get("/projets/{$this->projet->id}")->assertOk()->assertSee('Couloir 1er étage');
        $this->get("/taches/{$this->sienne->id}")->assertSee('Couloir 1er étage');
        $intrus = User::create(['name' => 'Tech Deux', 'email' => 'tech2@test.cd', 'password' => 'motdepasse1', 'role' => 'technicien']);
        $this->actingAs($intrus)->get("/documents/{$photo->id}")->assertForbidden();
        $this->get("/taches/{$this->sienne->id}")->assertForbidden();
        $this->post("/taches/{$this->sienne->id}/photos", ['justificatif' => UploadedFile::fake()->image('x.jpg')])->assertForbidden();
    }

    public function test_api_mobile_du_technicien(): void
    {
        Sanctum::actingAs($this->tech);
        $moi = $this->getJson('/api/moi')->assertOk()->json('utilisateur');
        $this->assertTrue($moi['taches']);
        $this->assertSame(['demandes' => true], $moi['droits']);

        $this->getJson('/api/mes-taches')->assertOk()->assertJsonPath('nb_ouvertes', 1)
            ->assertJsonPath('groupes.0.titre', "Aujourd'hui")->assertJsonPath('groupes.0.taches.0.titre', 'Pose des caméras')->assertJsonPath('groupes.0.taches.0.lieu', 'Hôtel Fleuve');
        $t = $this->getJson("/api/taches/{$this->sienne->id}")->assertOk()
            ->assertJsonPath('projet_visible', false)->assertJsonPath('modifiable', true)->assertJsonPath('lieu.adresse', 'Avenue du Port 12')
            ->assertJsonPath('precedente.ouvrable', false)->json();
        $this->assertArrayNotHasKey('telephone', $t['lieu']);
        $this->getJson("/api/taches/{$this->autre->id}")->assertForbidden();
        $this->getJson("/api/projets/{$this->projet->id}")->assertForbidden();
        $this->getJson('/api/stock')->assertForbidden();

        $this->postJson("/api/taches/{$this->sienne->id}", ['statut' => 'Terminé'])->assertOk();
        $this->post("/api/taches/{$this->sienne->id}/photos", ['justificatif' => UploadedFile::fake()->image('fin.jpg')], ['Accept' => 'application/json'])->assertCreated();
        $photos = $this->getJson("/api/taches/{$this->sienne->id}")->json('photos');
        $this->assertCount(1, $photos);
        $this->get('/api'.$photos[0]['image'])->assertOk();
        $this->getJson('/api/mes-taches?vue=terminees')->assertJsonPath('groupes.0.taches.0.photos', 1);

        $cal = collect($this->getJson('/api/calendrier')->json('evenements'))->pluck('texte')->all();
        $this->assertSame(['Pose des caméras'], $cal);
    }
}
