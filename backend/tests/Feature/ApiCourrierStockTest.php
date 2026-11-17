<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\Courrier;
use App\Models\Departement;
use App\Models\Projet;
use App\Models\Tiers;
use App\Models\User;
use App\Support\DeuxFacteurs;
use App\Support\Stock;
use Database\Seeders\ReferenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ApiCourrierStockTest extends TestCase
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
        if (DeuxFacteurs::obligatoire($u)) {
            $u->forceFill(['deux_facteurs_secret' => encrypt('JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP'), 'deux_facteurs_actif_le' => now()])->save();
        }

        return $u->fresh();
    }

    public function test_courrier_depuis_le_telephone(): void
    {
        Storage::fake();
        $secretaire = $this->user('secretariat');
        $direction = $this->user('direction');
        $chef = $this->user('chef_projet');
        $tech = Departement::create(['nom' => 'Technique', 'responsable_id' => $chef->id]);

        // Le secrétariat photographie un courrier reçu et le confie à la direction
        Sanctum::actingAs($secretaire);
        $this->getJson('/api/reference')->assertOk()->assertJsonPath('courrier.services.0.nom', 'Technique')->assertJsonPath('courrier.services.0.personnes.0.id', $chef->id);
        $this->postJson('/api/courriers', ['sens' => 'entrant', 'date' => today()->toDateString(), 'correspondant' => 'Mairie de Matadi', 'objet' => 'Autorisation de travaux',
            'type' => 'Courrier officiel', 'affecte_a' => $direction->id, 'justificatif' => UploadedFile::fake()->image('courrier.jpg')])
            ->assertCreated()->assertJsonPath('statut', 'À traiter');
        $c = Courrier::firstOrFail();
        $this->assertNotNull($c->fichier);
        $this->postJson('/api/courriers', ['sens' => 'entrant', 'date' => today()->toDateString(), 'objet' => 'Sans expéditeur', 'type' => 'Lettre'])->assertStatus(422);

        // La direction le voit, l'annote et le transmet au service Technique
        Sanctum::actingAs($direction);
        $this->getJson('/api/courriers?vue=mes')->assertOk()->assertJsonPath('courriers.0.numero', $c->numero);
        $fiche = $this->getJson("/api/courriers/{$c->id}")->assertOk()->assertJsonPath('annotable', true)->json();
        $this->assertSame("/courriers/{$c->id}/copie", $fiche['copie_image']);
        $this->get("/api/courriers/{$c->id}/copie")->assertOk();
        $this->postJson("/api/courriers/{$c->id}/annoter", ['mentions' => ['Pour attribution', 'Urgent'], 'texte' => 'À traiter cette semaine', 'departement_id' => $tech->id])
            ->assertOk()->assertJsonPath('message', 'Courrier transmis au service Technique.')->assertJsonPath('priorite', 'Urgente')->assertJsonPath('responsable', $chef->name);
        $this->postJson("/api/courriers/{$c->id}/annoter", ['mentions' => ['Inventée']])->assertStatus(422);

        // Le chef du service le fait avancer ; le circuit garde toutes les étapes
        Sanctum::actingAs($chef);
        $this->getJson('/api/courriers?vue=service')->assertOk()->assertJsonPath('courriers.0.service', 'Technique');
        $this->postJson("/api/courriers/{$c->id}/suivi", ['statut' => 'Traité', 'notes' => 'Autorisation obtenue'])->assertOk()->assertJsonPath('statut', 'Traité');
        $circuit = $this->getJson("/api/courriers/{$c->id}")->json('circuit');
        $this->assertSame(['imputation', 'transfert', 'statut'], array_column($circuit, 'type'));
        $this->assertSame(['Pour attribution', 'Urgent'], $circuit[1]['mentions']);

        // Un commercial sans lien avec le courrier ne le voit pas
        Sanctum::actingAs($this->user('commercial'));
        $this->getJson("/api/courriers/{$c->id}")->assertForbidden();
        $this->getJson('/api/courriers?vue=tous')->assertOk()->assertJsonCount(0, 'courriers');
        $this->postJson('/api/courriers', ['sens' => 'entrant', 'date' => today()->toDateString(), 'correspondant' => 'X', 'objet' => 'Y', 'type' => 'Lettre'])->assertForbidden();
    }

    public function test_courrier_sortant_et_reponse_depuis_le_telephone(): void
    {
        $secretaire = $this->user('secretariat');
        $client = Tiers::create(['type' => 'client', 'nom' => 'Port de Matadi']);
        Sanctum::actingAs($secretaire);
        $this->postJson('/api/courriers', ['sens' => 'entrant', 'date' => today()->toDateString(), 'tiers_id' => $client->id, 'objet' => "Appel d'offres", 'type' => "Appel d'offres"])->assertCreated();
        $recu = Courrier::firstOrFail();
        $fiche = $this->getJson("/api/courriers/{$recu->id}")->assertOk()->assertJsonPath('repondable', true)->assertJsonPath('tiers_id', $client->id)->json();

        // Courrier envoyé simple, puis réponse reliée au courrier reçu
        $this->postJson('/api/courriers', ['sens' => 'sortant', 'date' => today()->toDateString(), 'correspondant' => 'Mairie', 'objet' => 'Demande d\'autorisation', 'type' => 'Lettre', 'statut' => 'À envoyer'])
            ->assertCreated()->assertJsonPath('statut', 'À envoyer')->assertJsonPath('numero', 'CS-'.today()->year.'-0001');
        $this->postJson('/api/courriers', ['sens' => 'sortant', 'date' => today()->toDateString(), 'tiers_id' => $fiche['tiers_id'], 'correspondant' => $fiche['correspondant'],
            'objet' => 'Réponse : offre', 'type' => 'Lettre', 'statut' => 'Envoyé', 'reponse_a' => $recu->id, 'reference_externe' => 'SES/2026/014'])
            ->assertCreated()->assertJsonPath('statut', 'Envoyé');
        $reponse = Courrier::where('numero', 'CS-'.today()->year.'-0002')->firstOrFail();
        $this->assertSame($recu->id, $reponse->reponse_a);
        $this->assertSame($client->id, $reponse->tiers_id);
        $this->assertSame('Traité', $recu->fresh()->statut);
        $this->getJson("/api/courriers/{$recu->id}")->assertJsonPath('reponses.0.numero', $reponse->numero);
        $this->getJson("/api/courriers/{$reponse->id}")->assertJsonPath('origine.id', $recu->id);
        // Réponse reçue à un courrier envoyé « à envoyer » : reliée, et le courrier envoyé passe en « Envoyé »
        $lettre = Courrier::where('numero', 'CS-'.today()->year.'-0001')->firstOrFail();
        $this->postJson('/api/courriers', ['sens' => 'entrant', 'date' => today()->toDateString(), 'correspondant' => 'Mairie', 'objet' => 'Réponse : autorisation accordée', 'type' => 'Courrier officiel', 'reponse_a' => $lettre->id])
            ->assertCreated();
        $this->assertSame('Envoyé', $lettre->fresh()->statut);
        $this->getJson("/api/courriers/{$lettre->id}")->assertJsonPath('repondable', true)->assertJsonPath('reponses.0.objet', 'Réponse : autorisation accordée');
        $this->assertSame(1, collect($this->getJson('/api/courriers?vue=tous')->json('courriers'))->firstWhere('id', $lettre->id)['nb_reponses']);
        // Une réponse dans le même sens que l'origine est refusée
        $this->postJson('/api/courriers', ['sens' => 'sortant', 'date' => today()->toDateString(), 'correspondant' => 'X', 'objet' => 'Y', 'type' => 'Lettre', 'reponse_a' => $lettre->id])->assertStatus(422)->assertJsonValidationErrors('reponse_a');
        $this->get("/courriers/{$lettre->id}")->assertOk()->assertSee('Enregistrer la réponse reçue')->assertSee('Réponses reçues');
        $this->get('/courriers')->assertSee('réponse reçue');
        // Un statut d'entrant n'est pas accepté pour un sortant
        $this->postJson('/api/courriers', ['sens' => 'sortant', 'date' => today()->toDateString(), 'correspondant' => 'X', 'objet' => 'Y', 'type' => 'Lettre', 'statut' => 'À traiter'])->assertStatus(422);
    }

    public function test_stock_depuis_le_chantier(): void
    {
        $chef = $this->user('chef_projet');
        $commercial = $this->user('commercial');
        $projet = Projet::create(['nom' => 'Wifi hôtel', 'tiers_id' => Tiers::create(['type' => 'client', 'nom' => 'Hôtel'])->id, 'chef_id' => $chef->id, 'statut' => 'En cours', 'devise' => 'USD', 'montant' => 1000]);
        $a = Article::create(['reference' => 'ART-0001', 'nom' => 'Borne wifi', 'categorie' => 'Réseau et wifi', 'unite' => 'pièce', 'seuil' => 2]);
        Stock::mouvement($a, 'entree', ['quantite' => 5, 'prix_unitaire' => 80]);

        Sanctum::actingAs($chef);
        // Le chef de projet sort le matériel, sans voir les prix ni saisir d'achat
        $this->assertArrayNotHasKey('cmp', $this->getJson('/api/stock')->assertOk()->assertJsonPath('articles.0.quantite', 5)->json('articles.0'));
        $this->postJson("/api/stock/{$a->id}/mouvements", ['type' => 'entree', 'quantite' => 1, 'prix_unitaire' => 80])->assertForbidden();
        $this->getJson("/api/stock/{$a->id}")->assertOk()->assertJsonPath('modifiable', true)->assertJsonPath('projets.0.nom', 'Wifi hôtel');
        $this->postJson("/api/stock/{$a->id}/mouvements", ['type' => 'sortie', 'quantite' => '3,5', 'projet_id' => $projet->id])
            ->assertCreated()->assertJsonPath('quantite', 1.5)->assertJsonPath('alerte', true);
        $this->postJson("/api/stock/{$a->id}/mouvements", ['type' => 'sortie', 'quantite' => 9])->assertStatus(422)->assertJsonValidationErrors('quantite');
        $this->getJson('/api/stock?vue=alerte')->assertJsonCount(1, 'articles');

        // La direction consulte, prix compris, sans faire de mouvement ; le commercial n'a pas accès au stock
        Sanctum::actingAs($this->user('direction'));
        $this->getJson('/api/stock')->assertOk()->assertJsonPath('articles.0.cmp', 80);
        $this->postJson("/api/stock/{$a->id}/mouvements", ['type' => 'sortie', 'quantite' => 1])->assertForbidden();
        Sanctum::actingAs($commercial);
        $this->getJson('/api/stock')->assertForbidden();
        Sanctum::actingAs($this->user('secretariat'));
        $this->getJson('/api/stock')->assertForbidden();
    }
}
