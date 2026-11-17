<?php

namespace Tests\Feature;

use App\Console\Commands\EnvoyerRappels;
use App\Models\Article;
use App\Models\Categorie;
use App\Models\Compte;
use App\Models\Demande;
use App\Models\Departement;
use App\Models\Opportunite;
use App\Models\Projet;
use App\Models\Tiers;
use App\Models\User;
use App\Support\DeuxFacteurs;
use App\Support\Erp;
use App\Support\Permissions;
use Database\Seeders\ReferenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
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
        if (DeuxFacteurs::obligatoire($u)) {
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

        // Pas de stock pour le commercial ; quantités sans prix pour le chef de projet
        Article::create(['reference' => 'ART-0001', 'nom' => 'Caméra', 'categorie' => 'Câblage', 'unite' => 'pièce', 'quantite' => 3, 'cmp' => 68.5]);
        $this->get('/stock')->assertForbidden();
        $this->actingAs($chef)->get('/stock')->assertOk()->assertSee('Caméra')->assertDontSee('68,50')->assertDontSee('Valeur du stock');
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

    public function test_separation_des_taches_sur_les_depenses(): void
    {
        $financier = $this->user('financier');
        $financier2 = $this->user('financier', '2');
        $direction = $this->user('direction');
        $admin = $this->user('admin');
        $chef = $this->user('chef_projet');
        $caisse = Compte::create(['nom' => 'Caisse', 'type' => 'caisse', 'devise' => 'USD', 'solde_initial' => 5000]);

        // 1. Le caissier demande une petite somme : plus d'approbation d'office, et il ne peut pas la décaisser
        $this->actingAs($financier)->post('/demandes', ['montant' => 50, 'devise' => 'USD', 'motif' => 'Fournitures'])->assertRedirect();
        $d = Demande::firstOrFail();
        $this->assertSame('En attente', $d->statut);
        $this->post("/demandes/{$d->id}/payer", ['compte_id' => $caisse->id])->assertSessionHasErrors('compte_id');

        // 2. Approuvée par la direction : le demandeur ne peut toujours pas se payer, un autre caissier oui
        $this->actingAs($direction)->withSession(['deux_facteurs_ok' => true])->post("/demandes/{$d->id}/decision", ['decision' => 'Approuvée'])->assertSessionHasNoErrors();
        $this->actingAs($financier)->get('/demandes')->assertOk()->assertSee('une autre personne habilitée doit la décaisser');
        $this->post("/demandes/{$d->id}/payer", ['compte_id' => $caisse->id])->assertSessionHasErrors('compte_id');
        $this->assertSame('Approuvée', $d->fresh()->statut);
        $this->assertEquals(5000, $caisse->fresh()->solde());
        $this->actingAs($financier2)->post("/demandes/{$d->id}/payer", ['compte_id' => $caisse->id])->assertSessionHasNoErrors();
        $this->assertSame('Payée', $d->fresh()->statut);
        $this->assertEquals(4950, $caisse->fresh()->solde());
        $this->get('/demandes')->assertSee('Décaissée par '.$financier2->name);

        // 3. Personne ne valide sa propre demande ; celui qui approuve ne décaisse pas
        $this->actingAs($direction)->post('/demandes', ['montant' => 900, 'devise' => 'USD', 'motif' => 'Mission']);
        $d2 = Demande::orderByDesc('id')->first();
        $this->post("/demandes/{$d2->id}/decision", ['decision' => 'Approuvée'])->assertSessionHasErrors('decision');
        $this->assertSame('En attente', $d2->fresh()->statut);
        $this->actingAs($admin)->post("/demandes/{$d2->id}/decision", ['decision' => 'Approuvée'])->assertSessionHasNoErrors();
        $this->post("/demandes/{$d2->id}/payer", ['compte_id' => $caisse->id])->assertSessionHasErrors('compte_id'); // il l'a approuvée
        $this->actingAs($financier)->post("/demandes/{$d2->id}/payer", ['compte_id' => $caisse->id])->assertSessionHasNoErrors();

        // 4. Un autre profil sous le seuil : toujours approuvé d'office (il ne tient pas la caisse)
        $this->actingAs($chef)->post('/demandes', ['montant' => 50, 'devise' => 'USD', 'motif' => 'Vis']);
        $this->assertSame('Approuvée', Demande::orderByDesc('id')->first()->statut);

        // 5. Assouplissement pour une entreprise à un seul caissier : sa demande approuvée par un autre, il peut la décaisser
        $this->actingAs($financier)->post('/demandes', ['montant' => 30, 'devise' => 'USD', 'motif' => 'Carburant']);
        $d3 = Demande::orderByDesc('id')->first();
        $this->actingAs($direction)->post("/demandes/{$d3->id}/decision", ['decision' => 'Approuvée']);
        Erp::definir('caissier_decaisse_sa_demande', '1');
        $this->actingAs($financier)->post("/demandes/{$d3->id}/payer", ['compte_id' => $caisse->id])->assertSessionHasNoErrors();
        $this->assertSame('Payée', $d3->fresh()->statut);

        // L'API mobile applique la même règle
        $this->actingAs($direction)->post('/demandes', ['montant' => 800, 'devise' => 'USD', 'motif' => 'Autre mission']);
        $d4 = Demande::orderByDesc('id')->first();
        $this->postJson("/api/demandes/{$d4->id}/decision", ['decision' => 'Approuvée'])->assertStatus(422);
        $this->assertFalse(collect($this->getJson('/api/demandes')->json())->firstWhere('id', $d4->id)['validable']);
    }

    public function test_controle_des_decaissements_directs(): void
    {
        Storage::fake();
        $financier = $this->user('financier');
        $financier2 = $this->user('financier', '2');
        $direction = $this->user('direction');
        $caisse = Compte::create(['nom' => 'Caisse', 'type' => 'caisse', 'devise' => 'USD', 'solde_initial' => 1000]);
        $cat = Categorie::where('sens', 'depense')->value('id');
        $base = ['date' => today()->toDateString(), 'compte_id' => $caisse->id, 'sens' => 'sortie', 'categorie_id' => $cat];

        // Sans pièce : refusé ; avec pièce : accepté ; un encaissement n'exige rien
        $this->actingAs($financier)->post('/tresorerie/operations', $base + ['montant' => 40, 'libelle' => 'Carburant'])->assertSessionHasErrors('justificatif');
        $this->post('/tresorerie/operations', $base + ['montant' => 40, 'libelle' => 'Carburant', 'justificatif' => UploadedFile::fake()->image('recu.jpg')])->assertSessionHasNoErrors();
        $this->post('/tresorerie/operations', ['sens' => 'entree', 'montant' => 100, 'libelle' => 'Vente comptoir'] + $base)->assertSessionHasNoErrors();

        // Paramètre désactivé : la sortie sans pièce passe, mais sera signalée à la direction
        Erp::definir('justificatif_sorties_directes', '0');
        $this->post('/tresorerie/operations', ['montant' => 25, 'libelle' => 'Taxi', 'date' => today()->subDays(5)->toDateString()] + $base)->assertSessionHasNoErrors();

        // Une demande décaissée n'est pas un décaissement direct
        $this->actingAs($this->user('chef_projet'))->post('/demandes', ['montant' => 60, 'devise' => 'USD', 'motif' => 'Vis']);
        $this->actingAs($financier2)->post('/demandes/'.Demande::firstOrFail()->id.'/payer', ['compte_id' => $caisse->id])->assertSessionHasNoErrors();

        $lignes = EnvoyerRappels::sortiesDirectes();
        $this->assertSame('2 décaissement(s) pour 65,00 USD, dont 1 sans pièce justificative', $lignes[0]);
        $this->assertStringContainsString('Carburant', $lignes[1]);
        $this->assertStringContainsString('saisi par '.$financier->name, $lignes[1]);
        $this->assertStringContainsString('(daté du '.today()->subDays(5)->format('d/m/Y').') · SANS PIÈCE', $lignes[2]);
        $this->assertStringNotContainsString('Vis', implode(' ', $lignes));

        // Le récapitulatif du matin le montre à la direction, pas au financier
        $this->artisan('erp:rappels', ['--apercu' => true])
            ->expectsOutputToContain('Décaissements directs depuis hier')
            ->assertSuccessful();
        $sortie = Artisan::call('erp:rappels', ['--apercu' => true]);
        $texte = Artisan::output();
        $blocDirection = substr($texte, strpos($texte, '== '.$direction->email));
        $this->assertStringContainsString('Décaissements directs depuis hier', explode("\n== ", $blocDirection)[0]);
        $blocFinancier = strpos($texte, '== '.$financier->email) !== false ? explode("\n== ", substr($texte, strpos($texte, '== '.$financier->email)))[0] : '';
        $this->assertStringNotContainsString('Décaissements directs', $blocFinancier);
    }

    public function test_le_calendrier_ne_montre_que_ses_echeances_sauf_pour_la_direction(): void
    {
        $chef = $this->user('chef_projet');
        $technicien = $this->user('chef_projet', '2');
        $autreChef = $this->user('chef_projet', '3');
        $direction = $this->user('direction');
        $p = Projet::create(['nom' => 'Chantier A', 'chef_id' => $chef->id, 'statut' => 'En cours']);
        $q = Projet::create(['nom' => 'Chantier B', 'chef_id' => $autreChef->id, 'statut' => 'En cours']);
        $p->taches()->create(['titre' => 'Tirage câbles', 'echeance' => today(), 'responsable_id' => $technicien->id]);
        $q->taches()->create(['titre' => 'Pose caméras', 'echeance' => today(), 'responsable_id' => $technicien->id]);
        $q->taches()->create(['titre' => 'Réglage NVR', 'echeance' => today(), 'responsable_id' => $autreChef->id]);

        // Le technicien voit ses deux tâches, rien d'autre, et « voir tout » ne change rien
        $this->actingAs($technicien)->get('/calendrier?miennes=0')->assertOk()->assertSee('Tirage câbles')->assertSee('Pose caméras')
            ->assertDontSee('Réglage NVR')->assertDontSee('Voir tout')->assertDontSee('Seulement les miennes');
        // Le chef voit les tâches des projets qu'il dirige, pas celles des autres projets
        $this->actingAs($chef)->get('/calendrier')->assertSee('Tirage câbles')->assertDontSee('Pose caméras')->assertDontSee('Réglage NVR');
        $h = ['Authorization' => 'Bearer '.$chef->createToken('mobile')->plainTextToken];
        $textes = collect($this->getJson('/api/calendrier', $h)->assertOk()->json('evenements'))->pluck('texte');
        $this->assertSame(['Tirage câbles'], $textes->all());
        $this->assertArrayNotHasKey('calendrier_equipe', Permissions::droits('chef_projet'));

        // La direction voit toute l'équipe et peut filtrer sur les siennes
        $this->actingAs($direction)->get('/calendrier')->assertSee('Tirage câbles')->assertSee('Pose caméras')->assertSee('Réglage NVR')->assertSee('Seulement les miennes');
        $this->get('/calendrier?miennes=1')->assertDontSee('Pose caméras');
    }

    public function test_un_compte_desactive_perd_l_acces_immediatement(): void
    {
        $chef = $this->user('chef_projet');
        $jeton = $chef->createToken('mobile')->plainTextToken;
        $this->actingAs($chef)->get('/calendrier')->assertOk();
        $this->getJson('/api/calendrier', ['Authorization' => "Bearer $jeton"])->assertOk();

        // Désactivé directement en base (sans passer par l'écran d'administration qui coupe déjà sessions et jetons)
        $chef->forceFill(['actif' => false])->save();
        $this->actingAs($chef->fresh())->get('/calendrier')->assertRedirect('/connexion');
        auth()->forgetGuards();
        $this->getJson('/api/calendrier', ['Authorization' => "Bearer $jeton"])->assertUnauthorized();
        $this->assertSame(0, $chef->tokens()->count());
    }

    public function test_recherche_dans_les_longues_listes(): void
    {
        foreach (range(1, 30) as $i) {
            Tiers::create(['type' => $i % 2 ? 'client' : 'fournisseur', 'nom' => "Société $i"]);
        }
        Article::create(['reference' => 'ART-0001', 'nom' => 'Caméra', 'categorie' => 'Câblage', 'unite' => 'pièce']);

        // 20 résultats au plus, filtrés par le texte et par le type
        $this->actingAs($this->user('secretariat'));
        $this->getJson('/listes/tiers')->assertOk()->assertJsonCount(20);
        $this->getJson('/listes/tiers?q=Société 7')->assertOk()->assertJsonPath('0.nom', 'Société 7');
        $this->assertSame(['Fournisseur'], collect($this->getJson('/listes/fournisseurs')->json())->pluck('detail')->unique()->values()->all());
        // Les articles exigent le droit Stock ; le technicien n'a accès à aucune liste
        $this->getJson('/listes/articles')->assertForbidden();
        $this->actingAs($this->user('chef_projet'))->getJson('/listes/articles?q=cam')->assertOk()->assertJsonPath('0.nom', 'Caméra');
        $this->actingAs($this->user('technicien'))->getJson('/listes/tiers')->assertForbidden();
        $this->getJson('/listes/inconnue')->assertNotFound();
    }

    public function test_mot_de_passe_de_10_caracteres_avec_lettres_et_chiffres(): void
    {
        $this->actingAs($this->user('admin'));
        $base = ['name' => 'Nouvel employé', 'role' => 'technicien'];
        foreach (['court12' => 'trop court', 'motdepasselong' => 'sans chiffre', '1234567890' => 'sans lettre'] as $mdp => $raison) {
            $this->post('/admin/utilisateurs', $base + ['email' => "x$mdp@test.cd", 'password' => $mdp])->assertSessionHasErrors('password', $raison);
        }
        $this->post('/admin/utilisateurs', $base + ['email' => 'ok@test.cd', 'password' => 'chantier2026'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('users', ['email' => 'ok@test.cd']);
    }

    public function test_double_authentification_obligatoire_pour_tous_en_option(): void
    {
        $tech = $this->user('technicien');
        $jeton = $tech->createToken('mobile')->plainTextToken;
        $this->actingAs($tech)->get('/mes-taches')->assertOk(); // par défaut : facultative pour le technicien

        $this->actingAs($this->user('admin'))->post('/admin/parametres', ['entreprise' => 'Shalom', 'seuil_validation_usd' => 200, 'taux_defaut' => 2800,
            'delai_paiement_jours' => 30, 'deux_facteurs_tous' => 1])->assertSessionHasNoErrors();
        $this->assertSame('1', Erp::param('deux_facteurs_tous'));

        // Web : redirigé vers « Ma sécurité » ; mobile : jeton révoqué et connexion refusée tant que la 2FA n'est pas active
        $this->actingAs($tech->fresh())->get('/mes-taches')->assertRedirect('/securite');
        $this->assertSame(0, $tech->tokens()->count());
        auth()->forgetGuards();
        $this->getJson('/api/mes-taches', ['Authorization' => "Bearer $jeton"])->assertUnauthorized();
        $this->postJson('/api/connexion', ['email' => $tech->email, 'password' => 'motdepasse1'])->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'double authentification'));
    }
}
