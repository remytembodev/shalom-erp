<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\Courrier;
use App\Models\Departement;
use App\Models\Projet;
use App\Models\Tiers;
use App\Models\User;
use App\Support\DeuxFacteurs;
use App\Support\Notifications;
use App\Support\Stock;
use Database\Seeders\ReferenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CourrierEtStockTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        ReferenceSeeder::semer();
    }

    private function user(string $role, string $suffixe = ''): User
    {
        $u = User::create(['name' => ucfirst($role).' Test'.$suffixe, 'email' => "$role$suffixe@test.cd", 'password' => 'motdepasse1', 'role' => $role]);
        if (DeuxFacteurs::obligatoire($u)) {
            $u->forceFill(['deux_facteurs_secret' => encrypt('JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP'), 'deux_facteurs_actif_le' => now()])->save();
        }

        return $u->fresh();
    }

    public function test_registre_numerotation_affectation_et_reponse(): void
    {
        Storage::fake();
        $secretaire = $this->user('secretariat');
        $commercial = $this->user('commercial');
        $autre = $this->user('commercial', '2');
        $client = Tiers::create(['type' => 'client', 'nom' => 'Port de Matadi']);

        $this->actingAs($secretaire)->post('/courriers', [
            'sens' => 'entrant', 'date' => today()->toDateString(), 'tiers_id' => $client->id, 'objet' => "Appel d'offres vidéosurveillance",
            'type' => "Appel d'offres", 'priorite' => 'Urgente', 'affecte_a' => $commercial->id, 'echeance' => today()->addDays(5)->toDateString(),
            'fichier' => UploadedFile::fake()->create('ao.pdf', 120, 'application/pdf'),
        ])->assertRedirect();
        $this->post('/courriers', ['sens' => 'entrant', 'date' => today()->toDateString(), 'correspondant' => 'Mairie', 'objet' => 'Autorisation de travaux', 'type' => 'Courrier officiel'])->assertRedirect();
        // Ni fiche ni nom : refusé
        $this->post('/courriers', ['sens' => 'entrant', 'date' => today()->toDateString(), 'objet' => 'Sans expéditeur', 'type' => 'Lettre'])->assertSessionHasErrors('correspondant');

        $annee = today()->year;
        $ao = Courrier::where('numero', "CE-$annee-0001")->firstOrFail();
        $this->assertSame('À traiter', $ao->statut);
        $this->assertNotNull($ao->fichier);
        $this->assertTrue(Courrier::where('numero', "CE-$annee-0002")->exists());

        // Le commercial voit ce qui lui est confié, pas le reste ; la cloche le prévient
        $this->assertNotNull(collect(Notifications::pour($commercial))->firstWhere('groupe', 'Courrier'));
        $this->assertNotNull(collect(Notifications::pour($commercial))->firstWhere('groupe', 'Pour vous')); // l'avis « Courrier à traiter »
        $this->actingAs($commercial)->get('/courriers')->assertOk()->assertSee("CE-$annee-0001")->assertDontSee("CE-$annee-0002");
        $this->get('/courriers/'.$ao->id)->assertOk()->assertSee("Appel d'offres vidéosurveillance");
        $this->get('/courriers/'.$ao->id.'/fichier')->assertOk();
        $this->post('/courriers/'.$ao->id, ['statut' => 'En cours', 'notes' => 'Visite des quais prévue'])->assertRedirect();
        $this->assertSame('En cours', $ao->fresh()->statut);
        $this->post('/courriers', ['sens' => 'sortant', 'date' => today()->toDateString(), 'correspondant' => 'X', 'objet' => 'Y', 'type' => 'Lettre'])->assertForbidden();
        $this->actingAs($autre)->get('/courriers/'.$ao->id)->assertForbidden();

        // La réponse enregistrée est reliée et clôt le traitement
        $this->actingAs($secretaire)->post('/courriers', [
            'sens' => 'sortant', 'date' => today()->toDateString(), 'tiers_id' => $client->id, 'objet' => 'Réponse : offre technique', 'type' => 'Lettre', 'reponse_a' => $ao->id,
        ])->assertRedirect();
        $reponse = Courrier::where('numero', "CS-$annee-0001")->firstOrFail();
        $this->assertSame($ao->id, $reponse->reponse_a);
        $this->assertSame('Envoyé', $reponse->statut);
        $this->assertSame('Traité', $ao->fresh()->statut);
        $this->get('/courriers/'.$ao->id)->assertSee("CS-$annee-0001");
        $this->get('/courriers?format=csv')->assertOk()->assertHeader('content-type', 'text/csv; charset=utf-8');
        $this->get('/recherche?q=quais')->assertOk();
        $this->get('/recherche?q=offre')->assertSee("CS-$annee-0001");
    }

    public function test_courrier_confidentiel(): void
    {
        $secretaire = $this->user('secretariat');
        $direction = $this->user('direction');
        $this->actingAs($secretaire)->post('/courriers', ['sens' => 'entrant', 'date' => today()->toDateString(), 'correspondant' => 'Impôts', 'objet' => 'Contrôle fiscal',
            'type' => 'Courrier officiel', 'confidentiel' => '1', 'affecte_a' => $direction->id]);
        $c = Courrier::firstOrFail();
        $this->assertTrue($c->confidentiel);
        $this->get('/courriers/'.$c->id)->assertOk(); // l'auteur garde l'accès
        $secretaire2 = $this->user('secretariat', '2');
        $this->actingAs($secretaire2)->get('/courriers/'.$c->id)->assertForbidden();
        $this->get('/courriers')->assertDontSee('Contrôle fiscal');
        $this->actingAs($direction)->withSession(['deux_facteurs_ok' => true]);
        $this->assertTrue($c->visiblePar($direction));
        $this->assertSame('Courrier confidentiel', explode(' · ', collect(Notifications::pour($direction))->firstWhere('groupe', 'Courrier')['titre'])[1]);
    }

    public function test_stock_cout_moyen_sorties_retours_et_inventaire(): void
    {
        $chef = $this->user('chef_projet');
        $this->actingAs($this->user('financier'));
        $client = Tiers::create(['type' => 'client', 'nom' => 'Hôtel']);
        $projet = Projet::create(['nom' => 'Wifi hôtel', 'tiers_id' => $client->id, 'chef_id' => $chef->id, 'statut' => 'En cours', 'devise' => 'USD', 'montant' => 5000, 'debut' => today(), 'fin' => today()->addMonth()]);

        $this->post('/stock', ['nom' => 'Borne wifi', 'categorie' => 'Réseau et wifi', 'unite' => 'pièce', 'seuil' => '3', 'quantite_initiale' => '10', 'prix_initial' => '80'])->assertRedirect();
        $a = Article::firstOrFail();
        $this->assertSame('ART-0001', $a->reference);
        $this->assertEquals(10, $a->quantite);

        // Entrée à 92 : CMP = (10 × 80 + 5 × 92) / 15 = 84
        $this->post("/stock/{$a->id}/mouvements", ['type' => 'entree', 'quantite' => '5', 'prix_unitaire' => '92', 'date' => today()->toDateString()])->assertRedirect();
        $a->refresh();
        $this->assertEquals(15, $a->quantite);
        $this->assertEqualsWithDelta(84, $a->cmp, 0.0001);

        // Sortie de 12,5 (virgule acceptée) vers le projet, valorisée au CMP
        $this->post("/stock/{$a->id}/mouvements", ['type' => 'sortie', 'quantite' => '12,5', 'projet_id' => $projet->id, 'date' => today()->toDateString()])->assertRedirect()->assertSessionHasNoErrors();
        $a->refresh();
        $this->assertEquals(2.5, $a->quantite);
        $this->assertEqualsWithDelta(-1050, $a->mouvements()->first()->valeur, 0.01);

        // Sortie supérieure au stock : refusée, rien ne bouge
        $this->post("/stock/{$a->id}/mouvements", ['type' => 'sortie', 'quantite' => '3', 'date' => today()->toDateString()])->assertSessionHasErrors('quantite');
        $this->assertEquals(2.5, $a->fresh()->quantite);

        // Sous le seuil : alerte sous la cloche
        $this->assertSame('Stock', collect(Notifications::pour($chef))->firstWhere('groupe', 'Stock')['groupe']);

        // Retour de 1,5 puis inventaire à 3 (écart + 0,5, motif obligatoire)
        $this->post("/stock/{$a->id}/mouvements", ['type' => 'retour', 'quantite' => '1,5', 'projet_id' => $projet->id, 'date' => today()->toDateString()])->assertRedirect();
        $this->post("/stock/{$a->id}/mouvements", ['type' => 'inventaire', 'quantite' => '3', 'date' => today()->toDateString()])->assertSessionHasErrors('motif');
        $this->post("/stock/{$a->id}/mouvements", ['type' => 'inventaire', 'quantite' => '4,5', 'date' => today()->toDateString(), 'motif' => 'Comptage mensuel'])->assertSessionHasNoErrors();
        $a->refresh();
        $this->assertEquals(4.5, $a->quantite);
        $this->assertEqualsWithDelta(84, $a->cmp, 0.0001);
        $this->assertEquals(0.5, $a->mouvements()->first()->quantite);

        // Pages : liste, fiche, journal, projet (11 bornes consommées, 924 $)
        $this->get('/stock')->assertOk()->assertSee('Borne wifi');
        $this->get("/stock/{$a->id}")->assertOk()->assertSee('Wifi hôtel');
        $this->get('/stock/mouvements?format=csv')->assertOk();
        $this->get("/projets/{$projet->id}")->assertOk()->assertSee('Matériel prélevé sur le stock')->assertSee('924,00');

        // Le chef de projet voit les quantités prélevées, pas leur valeur, et ne saisit pas d'achat
        $this->actingAs($chef)->get("/projets/{$projet->id}")->assertOk()->assertSee('Borne wifi')->assertDontSee('924,00');
        $this->get("/stock/{$a->id}")->assertOk()->assertDontSee('84,00')->assertDontSee('Entrée</button>', false);
        $this->post("/stock/{$a->id}/mouvements", ['type' => 'entree', 'quantite' => '1', 'prix_unitaire' => '1', 'date' => today()->toDateString()])->assertForbidden();
        $this->post('/stock', ['nom' => 'Switch', 'categorie' => 'Réseau et wifi', 'unite' => 'pièce', 'quantite_initiale' => '2', 'prix_initial' => '50'])->assertForbidden();
    }

    public function test_droits_du_stock(): void
    {
        $a = Article::create(['reference' => 'ART-0001', 'nom' => 'Câble', 'categorie' => 'Câblage', 'unite' => 'mètre']);
        // Moindre privilège : le commercial n'a pas accès au stock, la direction le consulte sans le modifier
        $this->actingAs($this->user('commercial'))->get('/stock')->assertForbidden();
        $this->actingAs($this->user('direction'))->get('/stock')->assertOk();
        $this->post("/stock/{$a->id}/mouvements", ['type' => 'sortie', 'quantite' => '1', 'date' => today()->toDateString()])->assertForbidden();
        $this->actingAs($this->user('secretariat'))->get('/stock')->assertForbidden();

        $this->expectException(ValidationException::class);
        Stock::mouvement($a, 'sortie', ['quantite' => 1]);
    }

    public function test_hierarchie_annote_et_reaffecte_a_un_service(): void
    {
        $direction = $this->user('direction');
        $secretaire = $this->user('secretariat');
        $chefTech = $this->user('chef_projet');
        $technicien = $this->user('chef_projet', '2');
        $commercial = $this->user('commercial');
        $tech = Departement::create(['nom' => 'Technique', 'responsable_id' => $chefTech->id]);
        $com = Departement::create(['nom' => 'Commercial', 'responsable_id' => $commercial->id]);
        $technicien->update(['departement_id' => $tech->id]);
        $chefTech->update(['departement_id' => $tech->id]);

        // Le secrétariat oriente vers la direction
        $this->actingAs($secretaire)->post('/courriers', ['sens' => 'entrant', 'date' => today()->toDateString(), 'correspondant' => 'Hôtel', 'objet' => 'Panne du système', 'type' => 'Réclamation', 'affecte_a' => $direction->id]);
        $c = Courrier::firstOrFail();
        $this->assertCount(1, $c->annotations);

        // Le secrétariat ne peut que réaffecter : pas de mention
        $this->post("/courriers/{$c->id}/annoter", ['texte' => 'Je note']);
        $this->assertSame(1, $c->annotations()->count());

        // La direction annote et transmet au service Technique sans désigner de personne : le chef de service reçoit le courrier
        $this->actingAs($direction)->withSession(['deux_facteurs_ok' => true])
            ->post("/courriers/{$c->id}/annoter", ['mentions' => ['Pour attribution', 'Urgent'], 'texte' => 'Intervenir sous 48 h.', 'departement_id' => $tech->id])
            ->assertRedirect()->assertSessionHasNoErrors();
        $c->refresh();
        $this->assertSame($tech->id, $c->departement_id);
        $this->assertSame($chefTech->id, $c->affecte_a);
        $this->assertSame('Urgente', $c->priorite);
        $this->assertSame('Pour attribution · Urgent — Intervenir sous 48 h.', $c->instruction);
        $derniere = $c->annotations()->get()->last();
        $this->assertSame('transfert', $derniere->type);
        $this->assertSame('Pour attribution · Urgent', $derniere->mentions);

        // Une personne hors du service est refusée
        $this->post("/courriers/{$c->id}/annoter", ['departement_id' => $tech->id, 'affecte_a' => $commercial->id])->assertSessionHasErrors('affecte_a');
        // Rien à enregistrer : refusé
        $this->post("/courriers/{$c->id}/annoter", ['departement_id' => $tech->id, 'affecte_a' => $chefTech->id])->assertSessionHasErrors('texte');

        // Le chef du service voit, annote et confie à un membre
        $this->assertTrue($c->annotablePar($chefTech));
        $this->actingAs($chefTech)->get('/courriers?vue=service')->assertOk()->assertSee($c->numero);
        $this->post("/courriers/{$c->id}/annoter", ['mentions' => ['Me rendre compte'], 'departement_id' => $tech->id, 'affecte_a' => $technicien->id])->assertSessionHasNoErrors();
        $this->assertSame($technicien->id, $c->fresh()->affecte_a);

        // Le technicien traite mais n'annote pas ; un membre d'un autre service ne voit rien
        $this->assertFalse($c->fresh()->annotablePar($technicien));
        $this->actingAs($technicien)->get("/courriers/{$c->id}")->assertOk()->assertSee('Transmis au service Technique')->assertSee('Me rendre compte')->assertDontSee('Annoter / réaffecter');
        $this->post("/courriers/{$c->id}", ['statut' => 'Traité', 'notes' => 'Caméra remplacée'])->assertRedirect();
        $this->assertSame('statut', $c->annotations()->get()->last()->type);
        $this->actingAs($commercial)->get("/courriers/{$c->id}")->assertForbidden();

        // Réaffecté au service Commercial, le courrier repart en traitement
        $this->actingAs($direction)->post("/courriers/{$c->id}/annoter", ['departement_id' => $com->id, 'texte' => 'Proposer un contrat de maintenance.']);
        $c->refresh();
        $this->assertSame('En cours', $c->statut);
        $this->assertSame($commercial->id, $c->affecte_a);
        $this->assertCount(5, $c->annotations);
        $this->get("/courriers/{$c->id}")->assertSee('Circuit du courrier')->assertSee('Transmis au service Commercial');
    }

    public function test_administration_des_services(): void
    {
        $admin = $this->user('admin');
        $chef = $this->user('chef_projet');
        $this->actingAs($admin)->withSession(['deux_facteurs_ok' => true])
            ->post('/admin/departements', ['nom' => 'Technique', 'responsable_id' => $chef->id])->assertRedirect();
        $dep = Departement::firstOrFail();
        $this->assertSame($dep->id, $chef->fresh()->departement_id);
        $this->get('/admin')->assertOk()->assertSee("Services de l'entreprise", false)->assertSee('Technique');
        $this->post('/admin/departements', ['nom' => 'Technique'])->assertSessionHasErrors('nom');
    }
}
