<?php

namespace Tests\Feature;

use App\Models\Categorie;
use App\Models\Cloture;
use App\Models\Compte;
use App\Models\Demande;
use App\Models\Devis;
use App\Models\Facture;
use App\Models\Jalon;
use App\Models\Operation;
use App\Models\Opportunite;
use App\Models\Projet;
use App\Models\Tiers;
use App\Models\User;
use App\Support\DeuxFacteurs;
use Database\Seeders\ReferenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ScenarioCompletTest extends TestCase
{
    use RefreshDatabase;

    public const SECRET = 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP';

    /** Les profils sensibles ont la double authentification déjà active, comme en production. */
    private function utilisateur(string $role): User
    {
        $u = User::create(['name' => ucfirst($role), 'email' => "$role@test.cd", 'password' => 'motdepasse1', 'role' => $role]);
        if (DeuxFacteurs::obligatoire($u)) {
            $u->forceFill(['deux_facteurs_secret' => encrypt(self::SECRET), 'deux_facteurs_actif_le' => now()])->save();
        }

        return $u;
    }

    protected function setUp(): void
    {
        parent::setUp();
        ReferenceSeeder::semer();
    }

    public function test_installation_puis_connexion_et_verrouillage(): void
    {
        $this->get('/')->assertRedirect('/connexion');
        $this->get('/connexion')->assertRedirect('/installation');
        $this->get('/installation')->assertOk()->assertSee('Créer le compte administrateur');
        $this->post('/installation', ['name' => 'Admin', 'email' => 'Admin@Test.cd', 'password' => 'motdepasse1', 'password_confirmation' => 'motdepasse1'])->assertRedirect('/');
        // L'administrateur doit d'abord activer la double authentification
        $this->get('/')->assertRedirect('/securite');
        $this->get('/securite')->assertOk()->assertSee('Google Authenticator');
        $secret = session('deux_facteurs_provisoire');
        $this->post('/securite/activer', ['code' => '000000'])->assertSessionHasErrors('code');
        $this->post('/securite/activer', ['code' => DeuxFacteurs::code($secret, intdiv(time(), 30))])->assertRedirect('/securite');
        $this->get('/securite')->assertSee('Vos codes de secours');
        $this->get('/')->assertOk()->assertSee('Tableau de bord');
        $this->get('/installation')->assertNotFound();
        $this->post('/deconnexion');

        // Mot de passe correct : le code est ensuite demandé, sans ouvrir la session
        $this->get('/connexion')->assertOk()->assertSee('Se connecter');
        $this->post('/connexion', ['email' => 'admin@test.cd', 'password' => 'motdepasse1'])->assertRedirect('/connexion/code');
        $this->assertGuest();
        $this->get('/connexion/code')->assertOk()->assertSee('Valider');
        $this->get('/')->assertRedirect('/connexion');
        $this->post('/connexion/code', ['code' => '123456'])->assertSessionHasErrors('code');
        $this->assertGuest();
        // Le code de l'activation ne peut pas être rejoué ; on prend le suivant (tolérance de ± 30 s)
        $this->post('/connexion/code', ['code' => DeuxFacteurs::code($secret, intdiv(time(), 30))])->assertSessionHasErrors('code');
        $this->post('/connexion/code', ['code' => DeuxFacteurs::code($secret, intdiv(time(), 30) + 1)])->assertRedirect('/');
        $this->assertAuthenticated();
        $this->post('/deconnexion');

        User::query()->update(['echecs' => 0]);
        $this->app['cache']->flush(); // remet à zéro la limite de 10 tentatives par minute
        for ($i = 0; $i < 5; $i++) {
            $this->post('/connexion', ['email' => 'admin@test.cd', 'password' => 'faux'])->assertSessionHasErrors('email');
        }
        // Après 5 échecs, même le bon mot de passe est refusé pendant le verrouillage
        $this->post('/connexion', ['email' => 'admin@test.cd', 'password' => 'motdepasse1'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_scenario_de_bout_en_bout(): void
    {
        $commercial = $this->utilisateur('commercial');
        $financier = $this->utilisateur('financier');
        $chef = $this->utilisateur('chef_projet');
        $direction = $this->utilisateur('direction');
        $caisse = Compte::create(['nom' => 'Caisse USD', 'type' => 'caisse', 'devise' => 'USD', 'solde_initial' => 1000]);
        $caisseCdf = Compte::create(['nom' => 'Caisse CDF', 'type' => 'caisse', 'devise' => 'CDF', 'solde_initial' => 0]);

        // 1. Le commercial crée un prospect, la détection de doublon fonctionne
        $this->actingAs($commercial);
        $this->post('/prospects', ['type' => 'prospect', 'nom' => 'Kivu Logistique', 'telephone' => '+243 81 000 0001'])->assertRedirect();
        $tiers = Tiers::firstOrFail();
        $this->assertSame($commercial->id, $tiers->commercial_id);
        $this->post('/prospects', ['type' => 'prospect', 'nom' => 'Autre nom', 'telephone' => '+243810000001'])->assertStatus(422)->assertSee('Doublon possible');
        $this->assertSame(1, Tiers::count());

        // 2. Opportunité, relance, devis
        $this->post('/opportunites', ['tiers_id' => $tiers->id, 'titre' => 'Installation réseau', 'montant' => '4 000', 'devise' => 'USD', 'probabilite' => 60, 'date_prevue' => today()->addMonth()->toDateString()])->assertRedirect();
        $opp = Opportunite::firstOrFail();
        $this->post("/prospects/{$tiers->id}/relances", ['libelle' => 'Rappeler', 'echeance' => today()->toDateString()])->assertRedirect();
        $this->post('/devis', ['opportunite_id' => $opp->id, 'devise' => 'USD', 'remise_pct' => 10, 'taxe_pct' => 16,
            'lignes' => [['designation' => 'Câblage', 'quantite' => 2, 'prix' => 1500], ['designation' => 'Configuration', 'quantite' => 1, 'prix' => '2000']]])->assertRedirect();
        $devis = Devis::firstOrFail();
        $this->assertEqualsWithDelta(5000 * 0.9 * 1.16, $devis->total, 0.01); // 5 220,00
        $this->get("/devis/{$devis->id}")->assertOk()->assertSee('5 220,00 USD');
        $this->post("/devis/{$devis->id}/statut", ['statut' => 'Accepté'])->assertRedirect();

        // 3. Perdre sans motif est refusé ; gagner crée le client, le projet et les jalons
        $this->post("/opportunites/{$opp->id}/etape", ['etape' => 'Perdu'])->assertSessionHasErrors('motif_perte');
        $this->post("/opportunites/{$opp->id}/etape", ['etape' => 'Gagné'])->assertRedirect();
        $this->assertSame('client', $tiers->fresh()->type);
        $projet = Projet::firstOrFail();
        $this->assertEquals(5220, $projet->montant);
        $this->assertCount(2, $projet->jalons);
        $this->assertEquals(5220, $projet->jalons->sum('montant'));

        // Le commercial n'a pas accès à la trésorerie
        $this->get('/tresorerie')->assertForbidden();
        $this->get('/factures')->assertForbidden();

        // 4. La direction désigne le chef de projet, qui planifie et atteint le premier jalon
        $this->actingAs($direction);
        $this->post("/projets/{$projet->id}", ['nom' => $projet->nom, 'tiers_id' => $tiers->id, 'chef_id' => $chef->id, 'devise' => 'USD', 'montant' => 5220, 'statut' => 'En cours'])->assertRedirect();
        $this->actingAs($chef);
        $this->post("/projets/{$projet->id}/budgets", ['poste' => 'Matériel', 'montant' => 1000])->assertRedirect();
        $this->post("/projets/{$projet->id}/taches", ['titre' => 'Tirer les câbles', 'priorite' => 'Haute', 'responsable_id' => $chef->id, 'echeance' => today()->subDay()->toDateString()])->assertRedirect();
        $jalon = Jalon::orderBy('id')->firstOrFail();
        $this->post("/jalons/{$jalon->id}/atteint")->assertRedirect();
        $this->get('/factures/nouvelle?jalon='.$jalon->id)->assertForbidden();

        // 5. Demandes de dépense : sous le seuil = approuvée d'office, au-dessus = validation par la direction
        $this->post('/demandes', ['montant' => 150, 'devise' => 'USD', 'motif' => 'Connecteurs', 'projet_id' => $projet->id, 'poste' => 'Matériel'])->assertRedirect();
        $this->post('/demandes', ['montant' => 700, 'devise' => 'USD', 'motif' => 'Câbles', 'projet_id' => $projet->id, 'poste' => 'Matériel'])->assertRedirect();
        [$petite, $grosse] = Demande::orderBy('id')->get()->all();
        $this->assertSame('Approuvée', $petite->statut);
        $this->assertSame('En attente', $grosse->statut);
        $this->post("/demandes/{$grosse->id}/decision", ['decision' => 'Approuvée'])->assertForbidden();

        // 6. Le financier facture le jalon, encaisse en deux fois, dont une fois en CDF
        $this->actingAs($financier);
        $this->post("/demandes/{$grosse->id}/payer", ['compte_id' => $caisse->id])->assertSessionHasErrors('compte_id'); // pas encore approuvée
        $this->post('/tresorerie/taux', ['date' => today()->toDateString(), 'usd_cdf' => 2500])->assertRedirect();
        $this->get('/factures/nouvelle?jalon='.$jalon->id)->assertOk()->assertSee('Acompte');
        $this->post('/factures', ['tiers_id' => $tiers->id, 'devise' => 'USD', 'date' => today()->toDateString(), 'echeance' => today()->addDays(30)->toDateString(),
            'projet_id' => $projet->id, 'jalon_id' => $jalon->id, 'lignes' => [['designation' => 'Acompte', 'quantite' => 1, 'prix' => 1566]]])->assertRedirect();
        $facture = Facture::firstOrFail();
        $this->assertMatchesRegularExpression('/^F-\d{4}-0001$/', $facture->numero);
        $this->assertSame($facture->id, $jalon->fresh()->facture_id);

        $this->post("/factures/{$facture->id}/paiements", ['compte_id' => $caisse->id, 'montant' => 1000, 'date' => today()->toDateString(), 'mode' => 'Espèces'])->assertRedirect();
        $this->assertSame('Partielle', $facture->fresh()->statut());
        $this->post("/factures/{$facture->id}/paiements", ['compte_id' => $caisse->id, 'montant' => 9999, 'date' => today()->toDateString()])->assertSessionHasErrors('montant');
        $this->post("/factures/{$facture->id}/paiements", ['compte_id' => $caisseCdf->id, 'montant' => 566, 'date' => today()->toDateString(), 'mode' => 'Mobile money'])->assertRedirect();
        $this->assertSame('Payée', $facture->fresh()->statut());
        $this->assertEquals(2000, $caisse->solde());
        $this->assertEquals(566 * 2500, $caisseCdf->solde());
        $this->get('/recus/'.Operation::where('facture_id', $facture->id)->first()->id)->assertOk()->assertSee('REÇU');

        // 7. Décaissements : seuil de validation, puis dépenses rattachées au projet
        $cat = Categorie::where('sens', 'depense')->first()->id;
        $this->post('/tresorerie/operations', ['date' => today()->toDateString(), 'compte_id' => $caisse->id, 'sens' => 'sortie', 'montant' => 500, 'categorie_id' => $cat, 'libelle' => 'Hors circuit'])->assertSessionHasErrors('montant');
        $this->post("/demandes/{$petite->id}/payer", ['compte_id' => $caisse->id])->assertRedirect();
        $this->actingAs($direction)->post("/demandes/{$grosse->id}/decision", ['decision' => 'Approuvée'])->assertRedirect();
        $this->actingAs($financier)->post("/demandes/{$grosse->id}/payer", ['compte_id' => $caisse->id])->assertRedirect();
        $this->assertEquals(2000 - 150 - 700, $caisse->solde());
        $projet = $projet->fresh();
        $this->assertEquals(850, $projet->depenses());
        $this->assertEquals(850, $projet->depenses('Matériel'));
        $this->assertSame('alerte', $projet->alerteBudget()); // 85 % du budget
        $this->assertEquals(1566, $projet->encaisse());

        // 8. Annulation par écriture inverse : rien n'est supprimé, les soldes et la demande sont rétablis
        $op = Operation::find($grosse->fresh()->operation_id);
        // La caisse ne corrige pas elle-même : elle signale l'erreur à l'administrateur
        $this->post("/tresorerie/operations/{$op->id}/annuler", ['motif' => 'Erreur de caisse'])->assertForbidden();
        $this->actingAs($admin = $this->utilisateur('admin'))->post("/tresorerie/operations/{$op->id}/annuler", ['motif' => 'Erreur de caisse'])->assertRedirect();
        $this->actingAs($financier);
        $this->assertEquals(2000 - 150, $caisse->solde());
        $this->assertTrue($op->fresh()->annulee);
        $this->assertSame('Approuvée', $grosse->fresh()->statut);
        $this->assertEquals(150, $projet->fresh()->depenses());
        $this->assertSame(5, Operation::count()); // 2 paiements, 2 décaissements, 1 annulation : rien n'est supprimé

        // 9. Transfert avec change, clôture de caisse, pages de synthèse
        $this->post('/tresorerie/transferts', ['de_id' => $caisse->id, 'vers_id' => $caisseCdf->id, 'montant' => 100, 'date' => today()->toDateString()])->assertRedirect();
        $this->assertEquals(1750, $caisse->solde());
        $this->assertEquals(566 * 2500 + 250000, $caisseCdf->solde());
        $this->post('/tresorerie/clotures', ['compte_id' => $caisse->id, 'date' => today()->toDateString(), 'compte_reel' => 1740])->assertSessionHasErrors('justification');
        $this->post('/tresorerie/clotures', ['compte_id' => $caisse->id, 'date' => today()->toDateString(), 'compte_reel' => 1750])->assertSessionHasNoErrors();
        $this->assertEquals(1750, Cloture::firstOrFail()->theorique); // les opérations du jour sont comptées
        $this->get('/tresorerie/operations?au='.today()->toDateString())->assertSee('Paiement facture');
        $this->get('/tresorerie/rapports?du='.today()->toDateString().'&au='.today()->toDateString())->assertSee('Prestations de services');
        foreach (['/tresorerie', '/tresorerie/operations', '/tresorerie/operations?format=csv', '/factures', "/factures/{$facture->id}", '/tresorerie/echeancier',
            '/tresorerie/previsionnel', '/tresorerie/rapports', '/tresorerie/clotures', '/demandes', '/projets', "/projets/{$projet->id}", '/'] as $url) {
            $this->get($url)->assertOk();
        }
        $this->get('/prospects')->assertForbidden(); // le financier n'a pas besoin de la base commerciale
        $this->get('/admin')->assertForbidden();

        // 10. Tableau de bord de la direction et pages restantes
        $this->actingAs($direction);
        $this->get('/')->assertOk()->assertSee('Trésorerie totale')->assertSee('Installation réseau');
        foreach (['/pipeline', '/prospects/rapports', "/prospects/{$tiers->id}", "/opportunites/{$opp->id}", "/projets/{$projet->id}/kanban", "/projets/{$projet->id}/rapport", '/prospects/export'] as $url) {
            $this->get($url)->assertOk();
        }
        $this->actingAs($admin);
        $this->get('/admin')->assertOk();
        $this->get('/admin/journal')->assertOk()->assertSee('Opportunité gagnée');
    }

    public function test_cloisonnement_entre_commerciaux_et_chefs_de_projet(): void
    {
        $a = $this->utilisateur('commercial');
        $b = User::create(['name' => 'B', 'email' => 'b@test.cd', 'password' => 'motdepasse1', 'role' => 'commercial']);
        $tiers = Tiers::create(['nom' => 'Client de A', 'type' => 'client', 'commercial_id' => $a->id]);
        $projet = Projet::create(['nom' => 'Projet de A', 'tiers_id' => $tiers->id, 'chef_id' => null]);

        $this->actingAs($b);
        $this->get("/prospects/{$tiers->id}")->assertForbidden(); // un commercial ne voit que ses propres clients
        $this->get('/prospects')->assertOk()->assertDontSee('Client de A');
        $this->get('/pipeline')->assertOk()->assertDontSee('Client de A');
        $this->get('/recherche?q=Client')->assertOk()->assertDontSee('Client de A');
        $this->post("/prospects/{$tiers->id}", ['type' => 'client', 'nom' => 'Piraté'])->assertForbidden();
        $this->post("/prospects/{$tiers->id}/interactions", ['type' => 'Appel', 'date' => today()->toDateString(), 'compte_rendu' => 'x'])->assertForbidden();
        $this->get("/projets/{$projet->id}")->assertForbidden();
        $this->post("/projets/{$projet->id}", ['nom' => 'x', 'devise' => 'USD', 'statut' => 'En cours'])->assertForbidden();

        $chef = $this->utilisateur('chef_projet');
        $this->actingAs($chef);
        $this->get("/projets/{$projet->id}")->assertForbidden(); // ni chef du projet, ni tâche dessus
        $this->get('/prospects')->assertForbidden();
        $projet->taches()->create(['titre' => 'Pose', 'statut' => 'À faire', 'responsable_id' => $chef->id, 'priorite' => 'Normale']);
        $this->get("/projets/{$projet->id}")->assertOk(); // une tâche sur le projet : il le voit, sans pouvoir le modifier
        $this->post("/projets/{$projet->id}/taches", ['titre' => 'x', 'priorite' => 'Normale'])->assertForbidden();
        $this->post('/demandes', ['montant' => 10, 'devise' => 'USD', 'motif' => 'x', 'projet_id' => $projet->id])->assertForbidden();
    }

    public function test_api_mobile(): void
    {
        $commercial = $this->utilisateur('commercial');
        $this->postJson('/api/connexion', ['email' => 'commercial@test.cd', 'password' => 'faux'])->assertStatus(422);
        $token = $this->postJson('/api/connexion', ['email' => 'commercial@test.cd', 'password' => 'motdepasse1'])->assertOk()->json('token');
        $this->getJson('/api/prospects')->assertUnauthorized();
        $h = ['Authorization' => "Bearer $token"];

        $id = $this->postJson('/api/prospects', ['nom' => 'Hôtel Lac', 'telephone' => '0990000000', 'origine' => 'Terrain'], $h)->assertCreated()->json('id');
        $this->postJson('/api/prospects', ['nom' => 'hôtel lac'], $h)->assertStatus(409);
        $this->postJson("/api/prospects/$id/interactions", ['type' => 'Visite', 'compte_rendu' => 'Premier contact'], $h)->assertCreated();
        $this->postJson("/api/prospects/$id/relances", ['libelle' => 'Envoyer le devis', 'echeance' => today()->toDateString()], $h)->assertCreated();
        $this->getJson("/api/prospects/$id", $h)->assertOk()->assertJsonPath('interactions.0.type', 'Visite')->assertJsonPath('relances.0.libelle', 'Envoyer le devis');
        $this->getJson('/api/tableau-de-bord', $h)->assertOk()->assertJsonPath('tresorerie', null)->assertJsonPath('relances.0.tiers', 'Hôtel Lac');
        $this->getJson('/api/demandes', $h)->assertForbidden();
        $this->getJson('/api/projets', $h)->assertOk()->assertJsonCount(0);

        $chef = $this->utilisateur('chef_projet');
        $projet = Projet::create(['nom' => 'Chantier', 'chef_id' => $chef->id, 'statut' => 'En cours']);
        $tache = $projet->taches()->create(['titre' => 'Poser', 'responsable_id' => $chef->id]);
        $hc = ['Authorization' => 'Bearer '.$this->postJson('/api/connexion', ['email' => 'chef_projet@test.cd', 'password' => 'motdepasse1'])->json('token')];
        $this->app['auth']->forgetGuards();
        $this->postJson("/api/taches/{$tache->id}", ['statut' => 'Terminé'], $hc)->assertOk();
        $this->getJson("/api/projets/{$projet->id}", $hc)->assertOk()->assertJsonPath('avancement', 100)->assertJsonPath('finances.devise', 'USD');
        $this->postJson('/api/demandes', ['montant' => 5000, 'devise' => 'USD', 'motif' => 'Ciment', 'projet_id' => $projet->id], $hc)->assertCreated()->assertJsonPath('statut', 'En attente');
        $this->postJson('/api/demandes/'.Demande::firstOrFail()->id.'/decision', ['decision' => 'Approuvée'], $hc)->assertForbidden();
    }
}
