<?php

namespace Tests\Feature;

use App\Http\Controllers\ProjetController;
use App\Models\Categorie;
use App\Models\Compte;
use App\Models\Dette;
use App\Models\Devis;
use App\Models\Opportunite;
use App\Models\Projet;
use App\Models\Tiers;
use App\Models\User;
use App\Support\Caisse;
use App\Support\Erp;
use App\Support\Vente;
use Database\Seeders\ReferenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Priorité 3 de la revue : conditions de paiement paramétrables, validité des devis, marges du projet. */
class ReglesCommercialesTest extends TestCase
{
    use RefreshDatabase;

    private function compte(string $role): User
    {
        $u = User::create(['name' => "Compte $role", 'email' => "$role@test.cd", 'password' => 'motdepasse1', 'role' => $role]);
        $u->forceFill(['deux_facteurs_secret' => encrypt('JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP'), 'deux_facteurs_actif_le' => now()])->save();

        return $u;
    }

    protected function setUp(): void
    {
        parent::setUp();
        ReferenceSeeder::semer();
    }

    private function opportunite(Tiers $t, float $montant = 1000): Opportunite
    {
        return Opportunite::create(['tiers_id' => $t->id, 'titre' => 'Réseau wifi', 'montant' => $montant, 'devise' => 'USD', 'probabilite' => 50,
            'etape' => 'Négociation', 'date_prevue' => today()->addMonth()]);
    }

    public function test_l_echeancier_d_une_affaire_gagnee_suit_les_conditions_du_client(): void
    {
        $this->actingAs($this->compte('admin'));
        // Par défaut : 30 % à la commande
        $p = Vente::gagner($this->opportunite(Tiers::create(['type' => 'prospect', 'nom' => 'Hôtel'])));
        $this->assertSame([300.0, 700.0], $p->jalons()->orderBy('id')->pluck('montant')->map(fn ($m) => (float) $m)->all());

        // Paramètre de l'entreprise : 40 % ; client à 50 % ; client sans acompte
        Erp::definir('acompte_pct', '40');
        $p = Vente::gagner($this->opportunite(Tiers::create(['type' => 'prospect', 'nom' => 'Banque'])));
        $this->assertSame('Acompte à la commande (40 %)', $p->jalons()->orderBy('id')->value('nom'));
        $p = Vente::gagner($this->opportunite(Tiers::create(['type' => 'prospect', 'nom' => 'Clinique', 'acompte_pct' => 50])));
        $this->assertSame([500.0, 500.0], $p->jalons()->orderBy('id')->pluck('montant')->map(fn ($m) => (float) $m)->all());
        $p = Vente::gagner($this->opportunite(Tiers::create(['type' => 'prospect', 'nom' => 'ONG', 'acompte_pct' => 0])));
        $this->assertSame(['Paiement à la livraison'], $p->jalons()->pluck('nom')->all());
    }

    public function test_l_echeance_d_une_facture_suit_le_delai_du_client(): void
    {
        $this->actingAs($this->compte('admin'));
        $client = Tiers::create(['type' => 'client', 'nom' => 'Hôtel', 'delai_paiement_jours' => 60]);
        $f = Vente::facturer(['tiers_id' => $client->id, 'devise' => 'USD', 'date' => '2026-11-01'], [['designation' => 'Pose', 'quantite' => 1, 'prix' => 10]]);
        $this->assertSame('2026-12-31', $f->echeance->toDateString());

        // La fiche client enregistre ses conditions ; vides = celles de l'entreprise
        $this->post("/prospects/{$client->id}", ['type' => 'client', 'nom' => 'Hôtel', 'acompte_pct' => '', 'delai_paiement_jours' => '15'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(15, $client->fresh()->delaiPaiement());
        $this->assertEquals(30, $client->fresh()->acomptePct());
        $this->get('/factures/nouvelle')->assertOk()->assertSee('data-delai="15"', false);
    }

    public function test_un_devis_perime_ne_peut_etre_accepte_qu_apres_prolongation(): void
    {
        $this->actingAs($this->compte('admin'));
        $t = Tiers::create(['type' => 'prospect', 'nom' => 'Hôtel']);
        $o = $this->opportunite($t);
        $this->post('/devis', ['opportunite_id' => $o->id, 'devise' => 'USD', 'lignes' => [['designation' => 'Borne wifi', 'quantite' => 2, 'prix' => '150']]])->assertRedirect();
        $d = Devis::firstOrFail();
        $this->assertSame(today()->addDays(30)->toDateString(), $d->valide_jusqu->toDateString());
        $this->get('/devis/'.$d->id.'/pdf')->assertOk();

        $d->update(['statut' => 'Envoyé', 'valide_jusqu' => today()->subDay()]);
        $this->assertTrue($d->fresh()->expire());
        $this->get("/devis/{$d->id}")->assertSee('Expiré')->assertSee('Prolonger la validité');
        $this->post("/devis/{$d->id}/statut", ['statut' => 'Accepté'])->assertSessionHasErrors('statut');
        $this->assertSame('Envoyé', $d->fresh()->statut);

        $this->post("/devis/{$d->id}/validite", ['valide_jusqu' => today()->subDay()->toDateString()])->assertSessionHasErrors('valide_jusqu');
        $this->post("/devis/{$d->id}/validite", ['valide_jusqu' => today()->addDays(15)->toDateString()])->assertSessionHasNoErrors();
        $this->post("/devis/{$d->id}/statut", ['statut' => 'Accepté'])->assertSessionHasNoErrors();
        $this->assertSame('Accepté', $d->fresh()->statut);
    }

    public function test_marges_prevue_finale_et_resultat_a_date(): void
    {
        $this->actingAs($this->compte('admin'));
        $client = Tiers::create(['type' => 'client', 'nom' => 'Hôtel']);
        $caisse = Compte::create(['nom' => 'Caisse', 'type' => 'caisse', 'devise' => 'USD', 'solde_initial' => 5000]);
        $p = Projet::create(['nom' => 'Wifi', 'tiers_id' => $client->id, 'montant' => 1000, 'devise' => 'USD', 'debut' => today(), 'statut' => 'En cours']);
        $p->budgets()->create(['poste' => Projet::POSTES[0], 'montant' => 700]);
        Vente::facturer(['tiers_id' => $client->id, 'projet_id' => $p->id, 'devise' => 'USD'], [['designation' => 'Acompte', 'quantite' => 1, 'prix' => 300]]);
        Caisse::enregistrer(['compte_id' => $caisse->id, 'sens' => 'sortie', 'montant' => 400, 'projet_id' => $p->id, 'libelle' => 'Matériel',
            'categorie_id' => Categorie::where('sens', 'depense')->value('id')]);
        Dette::create(['libelle' => 'Facture câbles', 'montant' => 100, 'devise' => 'USD', 'echeance' => today()->addWeek(), 'projet_id' => $p->id]);

        $fin = ProjetController::finances($p->fresh());
        $this->assertEquals(500, $fin['couts']);            // 400 décaissés + 100 à payer
        $this->assertEquals(300, $fin['marge_prevue']);     // 1000 − 700
        $this->assertEquals(300, $fin['marge_finale']);     // coûts dans le budget
        $this->assertEquals(-200, $fin['resultat']);        // 300 facturés − 500 engagés : normal en début de projet
        $this->get("/projets/{$p->id}")->assertOk()->assertSee('Marge prévue')->assertSee('Résultat à date');

        // Coûts au-delà du budget : la marge estimée à la fin baisse d'autant
        Dette::create(['libelle' => 'Sous-traitance', 'montant' => 500, 'devise' => 'USD', 'echeance' => today()->addWeek(), 'projet_id' => $p->id]);
        $this->assertEquals(0, ProjetController::finances($p->fresh())['marge_finale']);
    }
}
