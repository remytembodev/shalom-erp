<?php

namespace Tests\Feature;

use App\Mail\MessageErp;
use App\Models\Categorie;
use App\Models\Compte;
use App\Models\Modele;
use App\Models\Operation;
use App\Models\Projet;
use App\Models\ReleveLigne;
use App\Models\Tache;
use App\Models\Tiers;
use App\Models\User;
use App\Support\Caisse;
use Database\Seeders\ReferenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class FonctionsSouhaitablesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        ReferenceSeeder::semer();
    }

    private function user(string $role, string $email = null): User
    {
        $u = User::create(['name' => ucfirst($role), 'email' => $email ?? "$role@test.cd", 'password' => 'motdepasse1', 'role' => $role]);
        if (\App\Support\DeuxFacteurs::obligatoire($u)) {
            $u->forceFill(['deux_facteurs_secret' => encrypt('JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP'), 'deux_facteurs_actif_le' => now()])->save();
        }

        return $u->fresh();
    }

    public function test_taches_dependances_commentaires_temps_gantt_calendrier_charge(): void
    {
        Mail::fake();
        $chef = $this->user('chef_projet');
        $autre = $this->user('chef_projet', 'autre@test.cd');
        $p = Projet::create(['nom' => 'Chantier', 'chef_id' => $chef->id, 'statut' => 'En cours', 'debut' => today()]);
        $a = $p->taches()->create(['titre' => 'Fondations', 'debut' => today(), 'echeance' => today()->addDays(4), 'responsable_id' => $autre->id]);
        $b = $p->taches()->create(['titre' => 'Murs', 'debut' => today()->addDays(5), 'echeance' => today()->addDays(9), 'responsable_id' => $autre->id]);

        $this->actingAs($chef);
        $base = ['titre' => 'Murs', 'priorite' => 'Normale', 'debut' => today()->addDays(5)->toDateString(), 'echeance' => today()->addDays(9)->toDateString()];
        $this->post("/taches/{$b->id}/details", $base + ['depend_de' => $a->id])->assertSessionHasNoErrors();
        // Une boucle de dépendances est refusée
        $this->post("/taches/{$a->id}/details", ['titre' => 'Fondations', 'priorite' => 'Normale', 'depend_de' => $b->id])->assertSessionHasErrors('depend_de');
        // « Murs » ne peut pas démarrer tant que « Fondations » n'est pas terminée
        $this->post("/taches/{$b->id}", ['statut' => 'En cours'])->assertSessionHasErrors('statut');
        $this->post("/taches/{$a->id}", ['statut' => 'Terminé'])->assertSessionHasNoErrors();
        $this->post("/taches/{$b->id}", ['statut' => 'En cours'])->assertSessionHasNoErrors();

        $this->post("/taches/{$a->id}/commentaires", ['texte' => 'Béton livré demain.'])->assertSessionHasNoErrors();
        Mail::assertSent(MessageErp::class, fn ($m) => $m->hasTo('autre@test.cd') && str_contains($m->sujet, 'commentaire'));
        Mail::assertNotSent(MessageErp::class, fn ($m) => $m->hasTo('chef_projet@test.cd'));

        $this->post("/taches/{$a->id}/temps", ['date' => today()->toDateString(), 'heures' => '2,5'])->assertSessionHasNoErrors();
        $this->post("/taches/{$a->id}/temps", ['date' => today()->toDateString(), 'heures' => '30'])->assertSessionHasErrors('heures');
        $this->assertEquals(2.5, $a->temps()->sum('heures'));
        $this->get("/taches/{$a->id}")->assertOk()->assertSee('Béton livré demain.')->assertSee('2,50 h');

        $this->get("/projets/{$p->id}/gantt")->assertOk()->assertSee('Fondations')->assertSee('après « Fondations »');
        $this->get('/calendrier')->assertOk()->assertSee('Murs');
        $this->get('/projets/charge')->assertOk()->assertSee('Murs')->assertDontSee('Fondations');

        // Un autre chef de projet ne modifie pas ce projet, et le commercial n'a pas la vue de charge
        $this->actingAs($autre)->post("/taches/{$b->id}/details", $base)->assertForbidden();
        $this->actingAs($this->user('commercial'))->get('/projets/charge')->assertForbidden();
        $this->get("/taches/{$a->id}")->assertForbidden();
    }

    public function test_modele_de_projet(): void
    {
        $chef = $this->user('chef_projet');
        $p = Projet::create(['nom' => 'Installation type', 'chef_id' => $chef->id, 'montant' => 1000, 'devise' => 'USD', 'debut' => '2026-01-05']);
        $ph = $p->phases()->create(['nom' => 'Pose']);
        $a = $p->taches()->create(['titre' => 'Relevés', 'debut' => '2026-01-05', 'echeance' => '2026-01-07']);
        $p->taches()->create(['titre' => 'Câblage', 'phase_id' => $ph->id, 'debut' => '2026-01-08', 'echeance' => '2026-01-15', 'depend_de' => $a->id, 'priorite' => 'Haute']);
        $p->budgets()->create(['poste' => 'Matériel', 'montant' => 400]);
        $p->jalons()->create(['nom' => 'Acompte', 'echeance' => '2026-01-05', 'montant' => 300]);

        $this->actingAs($chef)->post("/projets/{$p->id}/modele", ['nom' => 'Réseau standard'])->assertSessionHasNoErrors();
        $modele = Modele::firstOrFail();
        $this->post('/projets', ['nom' => 'Client B', 'devise' => 'USD', 'statut' => 'En préparation', 'montant' => 2000, 'debut' => '2026-03-02', 'modele_id' => $modele->id])->assertRedirect();
        $n = Projet::where('nom', 'Client B')->with(['taches', 'phases', 'budgets', 'jalons'])->firstOrFail();
        $this->assertCount(2, $n->taches);
        $cablage = $n->taches->firstWhere('titre', 'Câblage');
        $this->assertSame('2026-03-05', $cablage->debut->toDateString());   // + 3 jours
        $this->assertSame('2026-03-12', $cablage->echeance->toDateString()); // + 10 jours
        $this->assertSame($n->taches->firstWhere('titre', 'Relevés')->id, $cablage->depend_de);
        $this->assertSame('Haute', $cablage->priorite);
        $this->assertSame($n->phases->first()->id, $cablage->phase_id);
        $this->assertEquals(400, $n->budgets->first()->montant);
        $this->assertEquals(600, $n->jalons->first()->montant); // 30 % du nouveau contrat
    }

    public function test_rapprochement_bancaire(): void
    {
        $financier = $this->user('financier');
        $this->actingAs($financier);
        $banque = Compte::create(['nom' => 'Banque USD', 'type' => 'banque', 'devise' => 'USD', 'solde_initial' => 1000]);
        $cat = Categorie::first()->id;
        $e = Caisse::enregistrer(['compte_id' => $banque->id, 'sens' => 'entree', 'montant' => 500, 'date' => today()->subDays(6)->toDateString(), 'categorie_id' => $cat, 'libelle' => 'Virement client']);
        $s = Caisse::enregistrer(['compte_id' => $banque->id, 'sens' => 'sortie', 'montant' => 120.5, 'date' => today()->subDays(4)->toDateString(), 'categorie_id' => $cat, 'libelle' => 'Achat matériel']);
        $s2 = Caisse::enregistrer(['compte_id' => $banque->id, 'sens' => 'sortie', 'montant' => 50, 'date' => today()->subDays(2)->toDateString(), 'categorie_id' => $cat, 'libelle' => 'Chèque non encore débité']);

        $j = fn ($n) => today()->subDays($n)->format('d/m/Y');
        $csv = "Date;Libellé;Montant\n{$j(5)};VIR RECU CLIENT;500,00\n{$j(3)};ACHAT CB;-120,50\n{$j(1)};FRAIS DE TENUE DE COMPTE;-7,00\n";
        $fichier = UploadedFile::fake()->createWithContent('releve.csv', $csv);
        $this->post('/tresorerie/rapprochement/import', ['compte_id' => $banque->id, 'fichier' => $fichier])->assertRedirect()->assertSessionHas('ok');

        $this->assertNotNull($e->fresh()->rapproche_le);
        $this->assertNotNull($s->fresh()->rapproche_le);
        $this->assertNull($s2->fresh()->rapproche_le);
        $this->assertSame(1, ReleveLigne::whereNull('operation_id')->count()); // les frais bancaires, absents de l'ERP
        $this->get('/tresorerie/rapprochement?compte='.$banque->id)->assertOk()->assertSee('FRAIS DE TENUE DE COMPTE')->assertSee('Chèque non encore débité')->assertSee('1 379,50'); // solde pointé

        // Réimporter le même relevé ne crée pas de doublons
        $this->post('/tresorerie/rapprochement/import', ['compte_id' => $banque->id, 'fichier' => UploadedFile::fake()->createWithContent('releve.csv', $csv)]);
        $this->assertSame(3, ReleveLigne::count());

        // Saisie des frais puis pointage manuel avec la ligne du relevé
        $frais = Caisse::enregistrer(['compte_id' => $banque->id, 'sens' => 'sortie', 'montant' => 7, 'categorie_id' => $cat, 'libelle' => 'Frais bancaires']);
        $ligne = ReleveLigne::whereNull('operation_id')->first();
        $this->post('/tresorerie/rapprochement/pointer', ['operation_id' => $s2->id, 'ligne_id' => $ligne->id])->assertSessionHasErrors('ligne_id');
        $this->post('/tresorerie/rapprochement/pointer', ['operation_id' => $frais->id, 'ligne_id' => $ligne->id])->assertSessionHasNoErrors();
        $this->assertSame(0, ReleveLigne::whereNull('operation_id')->count());
        $this->post("/tresorerie/rapprochement/depointer/{$frais->id}")->assertSessionHasNoErrors();
        $this->assertNull($frais->fresh()->rapproche_le);

        $this->actingAs($this->user('direction'))->post('/tresorerie/rapprochement/pointer', ['operation_id' => $s2->id])->assertForbidden();
    }

    public function test_prevu_realise(): void
    {
        $this->actingAs($this->user('financier'));
        $caisse = Compte::create(['nom' => 'Caisse', 'type' => 'caisse', 'devise' => 'USD', 'solde_initial' => 1000]);
        $loyer = Categorie::where('nom', 'Loyer')->first();
        Caisse::enregistrer(['compte_id' => $caisse->id, 'sens' => 'sortie', 'montant' => 650, 'categorie_id' => $loyer->id, 'libelle' => 'Loyer']);
        $mois = today()->format('Y-m');
        $this->post('/tresorerie/prevu-realise', ['mois' => $mois, 'prevu' => [$loyer->id => '600'], 'reconduire' => 1])->assertRedirect();
        $this->get('/tresorerie/prevu-realise?mois='.$mois)->assertOk()->assertSee('+50,00')->assertSee('108 %');
        $this->assertDatabaseHas('previsions', ['mois' => today()->addMonthNoOverflow()->format('Y-m'), 'categorie_id' => $loyer->id]);
    }

    public function test_recherche_globale_respecte_les_droits(): void
    {
        $commercial = $this->user('commercial');
        $financier = $this->user('financier');
        $t = Tiers::create(['nom' => 'Zénith Hôtel', 'type' => 'client', 'commercial_id' => $commercial->id]);
        Projet::create(['nom' => 'Zénith wifi', 'tiers_id' => $t->id]);
        Projet::create(['nom' => 'Zénith secret', 'tiers_id' => Tiers::create(['nom' => 'Autre', 'type' => 'client'])->id]);
        $this->actingAs($financier);
        \App\Support\Vente::facturer(['tiers_id' => $t->id, 'devise' => 'USD'], [['designation' => 'x', 'quantite' => 1, 'prix' => 10]]);

        $this->get('/recherche?q=zénith')->assertOk()->assertSee('Zénith Hôtel')->assertSee('Factures')->assertSee('Zénith secret');
        // Le commercial ne voit ni les factures ni les projets des clients des autres
        $this->actingAs($commercial)->get('/recherche?q=Zénith')->assertOk()->assertSee('Zénith wifi')->assertDontSee('Zénith secret')->assertDontSee('Factures');
        $this->get('/recherche?q=%25')->assertOk()->assertDontSee('Zénith');
    }

    public function test_api_mobile_des_nouvelles_fonctions(): void
    {
        Mail::fake();
        $chef = $this->user('chef_projet');
        $commercial = $this->user('commercial');
        $client = Tiers::create(['nom' => 'Zénith Hôtel', 'type' => 'client', 'commercial_id' => $commercial->id]);
        $p = Projet::create(['nom' => 'Zénith wifi', 'tiers_id' => $client->id, 'chef_id' => $chef->id, 'statut' => 'En cours']);
        $a = $p->taches()->create(['titre' => 'Relevés', 'debut' => today(), 'echeance' => today()->addDays(2), 'responsable_id' => $chef->id]);
        $b = $p->taches()->create(['titre' => 'Pose', 'debut' => today()->addDays(3), 'echeance' => today()->addDays(6), 'depend_de' => $a->id, 'responsable_id' => $chef->id]);
        $jeton = fn ($email) => ['Authorization' => 'Bearer '.$this->postJson('/api/connexion', ['email' => $email, 'password' => 'motdepasse1'])->json('token')];
        $h = $jeton('chef_projet@test.cd');

        $this->postJson("/api/taches/{$b->id}", ['statut' => 'En cours'], $h)->assertStatus(422);
        $this->postJson("/api/taches/{$a->id}/commentaires", ['texte' => 'Accès au toit confirmé'], $h)->assertCreated();
        $this->postJson("/api/taches/{$a->id}/temps", ['heures' => '3,5', 'note' => 'Mesures'], $h)->assertCreated();
        $this->postJson("/api/taches/{$a->id}/temps", ['heures' => 40], $h)->assertStatus(422);
        $this->getJson("/api/taches/{$a->id}", $h)->assertOk()->assertJsonPath('commentaires.0.texte', 'Accès au toit confirmé')->assertJsonPath('heures_total', 3.5)->assertJsonPath('modifiable', true);
        $this->getJson("/api/taches/{$b->id}", $h)->assertOk()->assertJsonPath('bloquee', true)->assertJsonPath('precedente.titre', 'Relevés');
        $this->getJson("/api/projets/{$p->id}", $h)->assertOk()->assertJsonPath('taches.1.depend_de', $a->id)->assertJsonPath('taches.0.debut', today()->toDateString());

        $cal = $this->getJson('/api/calendrier', $h)->assertOk()->json('evenements');
        $this->assertSame(['nom' => 'tache', 'id' => $a->id], collect($cal)->firstWhere('texte', 'Relevés')['cible']);
        $this->getJson('/api/recherche?q=Zénith', $h)->assertOk()->assertJsonPath('0.titre', 'Projets'); // le chef de projet n'a pas accès à la base commerciale
        $this->assertNotContains('Prospects, clients et fournisseurs', collect($this->getJson('/api/recherche?q=Zénith', $h)->json())->pluck('titre')->all());
        $this->getJson('/api/charge', $h)->assertOk()->assertJsonPath('personnes.0.ouvertes', 2)->assertJsonPath('personnes.0.heures_semaine', 3.5);

        // Le commercial voit le projet de son client et peut commenter, mais ne saisit pas de temps et n'a pas la charge
        $this->app['auth']->forgetGuards();
        $hc = $jeton('commercial@test.cd');
        $this->getJson("/api/taches/{$a->id}", $hc)->assertOk()->assertJsonPath('modifiable', false);
        $this->postJson("/api/taches/{$a->id}/commentaires", ['texte' => 'Le client demande la date'], $hc)->assertCreated();
        Mail::assertSent(MessageErp::class, fn ($m) => $m->hasTo('chef_projet@test.cd'));
        $this->postJson("/api/taches/{$a->id}/temps", ['heures' => 1], $hc)->assertForbidden();
        $this->getJson('/api/charge', $hc)->assertForbidden();
        $autre = Projet::create(['nom' => 'Autre', 'statut' => 'En cours'])->taches()->create(['titre' => 'Secret']);
        $this->getJson("/api/taches/{$autre->id}", $hc)->assertForbidden();
    }
}
