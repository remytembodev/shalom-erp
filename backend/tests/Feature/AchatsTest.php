<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\BonCommande;
use App\Models\Dette;
use App\Models\Facture;
use App\Models\FactureFournisseur;
use App\Models\Tiers;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Achats et fournisseurs (direction seulement) et lignes de facture en nombre illimité. */
class AchatsTest extends TestCase
{
    use RefreshDatabase;

    private function compte(string $role): User
    {
        $u = User::create(['name' => ucfirst($role), 'email' => "$role@test.cd", 'password' => 'motdepasse1', 'role' => $role]);
        $u->forceFill(['deux_facteurs_secret' => encrypt('JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP'), 'deux_facteurs_actif_le' => now()])->save();

        return $u;
    }

    public function test_seule_la_direction_et_l_administrateur_accedent_aux_achats(): void
    {
        foreach (['commercial', 'financier', 'chef_projet', 'technicien', 'secretariat'] as $role) {
            $this->actingAs($this->compte($role))->get('/achats')->assertForbidden();
            $this->post('/achats/fournisseurs', ['nom' => 'X'])->assertForbidden();
        }
        $this->actingAs($this->compte('direction'))->get('/achats')->assertOk()->assertSee('Achats et fournisseurs');
        $this->get('/achats/fournisseurs')->assertOk();
        $this->get('/achats/factures')->assertOk();
        $this->get('/achats/commandes/nouvelle')->assertOk();
        $this->actingAs($this->compte('admin'))->get('/achats')->assertOk();
    }

    public function test_commande_reception_entree_en_stock_puis_facture_et_dette(): void
    {
        $this->actingAs($this->compte('direction'));
        $this->post('/achats/fournisseurs', ['nom' => 'Sécurité Plus', 'telephone' => '+243 81 000 0000'])->assertRedirect();
        $f = Tiers::where('nom', 'Sécurité Plus')->firstOrFail();
        $this->assertSame('fournisseur', $f->type);
        $camera = Article::create(['nom' => 'Caméra dôme', 'reference' => 'CAM-1', 'categorie' => 'Autre', 'unite' => 'pièce', 'quantite' => 0, 'cmp' => 0, 'seuil' => 0, 'actif' => true]);

        // 12 lignes : plus que les anciens formulaires n'en permettaient
        $lignes = [['article_id' => $camera->id, 'designation' => '', 'quantite' => '10', 'prix' => '50']];
        for ($i = 1; $i <= 11; $i++) {
            $lignes[] = ['article_id' => '', 'designation' => "Accessoire $i", 'quantite' => '1', 'prix' => '10'];
        }
        $lignes[] = ['article_id' => '', 'designation' => '', 'quantite' => '1', 'prix' => '']; // ligne vide ignorée
        $this->post('/achats/commandes', ['tiers_id' => $f->id, 'date' => today()->toDateString(), 'devise' => 'USD', 'lignes' => $lignes, 'commander' => 1])->assertRedirect();
        $bc = BonCommande::with('lignes')->firstOrFail();
        $this->assertSame('Commandé', $bc->statut);
        $this->assertCount(12, $bc->lignes);
        $this->assertSame('Caméra dôme', $bc->lignes[0]->designation);
        $this->assertEquals(610, $bc->total);
        $this->get("/achats/commandes/{$bc->id}")->assertOk()->assertSee('Accessoire 11');
        $this->get("/achats/commandes/{$bc->id}/pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');

        // Réception partielle : 4 caméras sur 10 → entrée en stock au prix de la commande
        $l = $bc->lignes[0];
        $this->post("/achats/commandes/{$bc->id}/receptions", ['date' => today()->toDateString(), 'reference' => 'BL-77', 'quantites' => [$l->id => '4']])->assertRedirect();
        $this->assertEquals(4, $camera->fresh()->quantite);
        $this->assertEquals(50, $camera->fresh()->cmp);
        $this->assertSame('Reçu partiellement', $bc->fresh()->statut);
        // On ne reçoit pas plus que commandé
        $this->post("/achats/commandes/{$bc->id}/receptions", ['date' => today()->toDateString(), 'quantites' => [$l->id => '7']])->assertSessionHasErrors('quantites');
        $this->assertEquals(4, $camera->fresh()->quantite);

        // Facture supérieure à ce qui est reçu (200 + 0) sans motif → refusée ; avec motif → dette créée
        $facture = ['tiers_id' => $f->id, 'bon_commande_id' => $bc->id, 'numero_fournisseur' => 'F-2026-15', 'date' => today()->toDateString(),
            'echeance' => today()->addDays(30)->toDateString(), 'devise' => 'USD', 'montant' => '230'];
        $this->post('/achats/factures', $facture)->assertSessionHasErrors('motif_ecart');
        $this->assertSame(0, Dette::count());
        $this->post('/achats/factures', $facture + ['motif_ecart' => 'Transport facturé en plus'])->assertRedirect("/achats/commandes/{$bc->id}");
        $dette = Dette::firstOrFail();
        $this->assertEquals(230, $dette->montant);
        $this->assertFalse($dette->payee);
        $this->assertStringContainsString('F-2026-15', $dette->libelle);
        // Même numéro chez le même fournisseur : doublon refusé
        $this->post('/achats/factures', $facture + ['motif_ecart' => 'x'])->assertSessionHasErrors('numero_fournisseur');

        // Annulation : la dette disparaît de l'échéancier
        $ff = FactureFournisseur::firstOrFail();
        $this->post("/achats/factures/{$ff->id}/annuler")->assertRedirect();
        $this->assertTrue($ff->fresh()->annulee);
        $this->assertSame(0, Dette::count());

        // Une commande reçue ne s'annule plus
        $this->post("/achats/commandes/{$bc->id}/statut", ['action' => 'annuler'])->assertSessionHasErrors('action');
        $this->assertSame('Reçu partiellement', $bc->fresh()->statut);
        $this->get("/achats/fournisseurs/{$f->id}")->assertOk()->assertSee($bc->numero);
    }

    public function test_facture_conforme_a_la_reception_sans_motif(): void
    {
        $this->actingAs($this->compte('direction'));
        $f = Tiers::create(['type' => 'fournisseur', 'nom' => 'Câbles SARL']);
        $this->post('/achats/commandes', ['tiers_id' => $f->id, 'date' => today()->toDateString(), 'devise' => 'USD',
            'lignes' => [['designation' => 'Câble réseau', 'quantite' => '3', 'prix' => '20']]])->assertRedirect();
        $bc = BonCommande::firstOrFail();
        $this->assertSame('Brouillon', $bc->statut);
        $this->post("/achats/commandes/{$bc->id}", ['tiers_id' => $f->id, 'date' => today()->toDateString(), 'devise' => 'USD',
            'lignes' => [['designation' => 'Câble réseau', 'quantite' => '5', 'prix' => '20']]])->assertRedirect();
        $this->assertEquals(100, $bc->fresh()->total);
        $this->post("/achats/commandes/{$bc->id}/statut", ['action' => 'commander'])->assertRedirect();
        $ligne = $bc->lignes()->first();
        $this->post("/achats/commandes/{$bc->id}/receptions", ['date' => today()->toDateString(), 'quantites' => [$ligne->id => '5']])->assertRedirect();
        $this->assertSame('Reçu', $bc->fresh()->statut);
        $this->post('/achats/factures', ['tiers_id' => $f->id, 'bon_commande_id' => $bc->id, 'numero_fournisseur' => 'A1', 'date' => today()->toDateString(),
            'echeance' => today()->toDateString(), 'devise' => 'USD', 'montant' => '100'])->assertSessionHasNoErrors();
        $this->assertSame(1, Dette::count());
    }

    public function test_une_facture_client_accepte_autant_de_lignes_que_necessaire(): void
    {
        $this->actingAs($this->compte('financier'));
        $client = Tiers::create(['type' => 'client', 'nom' => 'Client Matadi']);
        $lignes = [];
        for ($i = 0; $i < 15; $i++) {
            $lignes[$i * 3] = ['designation' => "Poste $i", 'quantite' => '2', 'prix' => '5']; // numéros non contigus (lignes retirées)
        }
        $this->get('/factures/nouvelle')->assertOk()->assertSee('data-ajouter-ligne', false);
        $this->post('/factures', ['tiers_id' => $client->id, 'devise' => 'USD', 'date' => today()->toDateString(), 'echeance' => today()->addDays(30)->toDateString(),
            'lignes' => $lignes])->assertRedirect();
        $f = Facture::with('lignes')->firstOrFail();
        $this->assertCount(15, $f->lignes);
        $this->assertEquals(150, $f->total);
    }

    public function test_achats_sur_mobile_commande_reception_hors_ligne_et_facture(): void
    {
        Sanctum::actingAs($this->compte('chef_projet'));
        $this->getJson('/api/achats')->assertForbidden();

        Sanctum::actingAs($this->compte('direction'));
        $f = Tiers::create(['type' => 'fournisseur', 'nom' => 'Énergie Bas-Congo', 'telephone' => '+243 89 000 0000']);
        $batterie = Article::create(['nom' => 'Batterie 12 V', 'reference' => 'BAT-12', 'categorie' => 'Énergie', 'unite' => 'pièce', 'quantite' => 2, 'cmp' => 30, 'seuil' => 0, 'actif' => true]);
        $this->getJson('/api/achats/reference')->assertOk()->assertJsonPath('fournisseurs.0.nom', 'Énergie Bas-Congo')->assertJsonPath('articles.0.prix', 30);

        $this->postJson('/api/achats/commandes', ['tiers_id' => $f->id, 'date' => today()->toDateString(), 'devise' => 'USD', 'lignes' => []])->assertStatus(422)->assertJsonValidationErrors('lignes');
        $id = $this->postJson('/api/achats/commandes', ['tiers_id' => $f->id, 'date' => today()->subDays(5)->toDateString(), 'devise' => 'USD', 'livraison_prevue' => today()->subDay()->toDateString(),
            'lignes' => [['article_id' => $batterie->id, 'quantite' => '4', 'prix' => '35'], ['designation' => 'Livraison', 'quantite' => '1', 'prix' => '20']]])
            ->assertCreated()->json('id');
        $this->assertSame('Brouillon', BonCommande::find($id)->statut);
        $this->postJson("/api/achats/commandes/$id/statut", ['action' => 'commander'])->assertOk();

        $fiche = $this->getJson("/api/achats/commandes/$id")->assertOk()->assertJsonPath('total', 160)->assertJsonPath('actions.receptionner', true)->json();
        $this->getJson('/api/achats')->assertJsonPath('chiffres.en_retard', 1)->assertJsonPath('commandes.0.retard', true);
        $this->getJson('/api/achats?vue=en_retard')->assertJsonCount(1, 'commandes');
        $this->get('/achats?vue='.urlencode('En retard'))->assertOk()->assertSee('Livraisons en retard');

        // Réception envoyée deux fois (file hors ligne rejouée) : comptée une seule fois grâce à la clé d'idempotence
        $corps = ['quantites' => [$fiche['lignes'][0]['id'] => '4', $fiche['lignes'][1]['id'] => '1'], 'reference' => 'BL-9'];
        $this->postJson("/api/achats/commandes/$id/receptions", $corps, ['Idempotency-Key' => 'reception-0001'])->assertOk()->assertJsonPath('statut', 'Reçu');
        $this->postJson("/api/achats/commandes/$id/receptions", $corps, ['Idempotency-Key' => 'reception-0001'])->assertOk();
        $this->assertEquals(6, $batterie->fresh()->quantite);

        $this->postJson('/api/achats/factures', ['tiers_id' => $f->id, 'bon_commande_id' => $id, 'numero_fournisseur' => 'EB-1', 'date' => today()->toDateString(),
            'echeance' => today()->addDays(15)->toDateString(), 'devise' => 'USD', 'montant' => '170'])->assertStatus(422)->assertJsonValidationErrors('motif_ecart');
        $this->postJson('/api/achats/factures', ['tiers_id' => $f->id, 'bon_commande_id' => $id, 'numero_fournisseur' => 'EB-1', 'date' => today()->toDateString(),
            'echeance' => today()->addDays(15)->toDateString(), 'devise' => 'USD', 'montant' => '160'])->assertCreated();
        $this->getJson('/api/achats/factures')->assertOk()->assertJsonPath('0.etat', 'À payer');
        $this->getJson('/api/achats/fournisseurs')->assertOk()->assertJsonPath('0.a_payer.0.montant', 160);
    }
}
