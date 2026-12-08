<?php

namespace Tests\Feature;

use App\Models\Categorie;
use App\Models\Compte;
use App\Models\Projet;
use App\Models\Taux;
use App\Models\Tiers;
use App\Models\User;
use App\Support\Caisse;
use App\Support\Erp;
use App\Support\Vente;
use Database\Seeders\ReferenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Finitions de la revue : catégorie des encaissements, taux passés protégés, statut de tâche sans rechargement, accords. */
class FinitionsRevueTest extends TestCase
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

    public function test_le_paiement_d_une_facture_va_dans_la_categorie_choisie(): void
    {
        $this->actingAs($this->compte('admin'));
        $client = Tiers::create(['type' => 'client', 'nom' => 'Hôtel']);
        $caisse = Compte::create(['nom' => 'Caisse', 'type' => 'caisse', 'devise' => 'USD', 'solde_initial' => 0]);
        $f = Vente::facturer(['tiers_id' => $client->id, 'devise' => 'USD'], [['designation' => 'Pose', 'quantite' => 1, 'prix' => 100]]);

        // Par défaut : « Prestations de services », pas la première recette venue
        $op = Caisse::payerFacture($f, $caisse, 40, today()->toDateString(), null);
        $this->assertSame('Prestations de services', $op->categorie->nom);

        $autre = Categorie::where('nom', 'Autres recettes')->firstOrFail();
        $this->post('/admin/parametres', array_merge(Erp::params(), ['categorie_encaissement' => $autre->id]))->assertSessionHasNoErrors();
        Erp::oublier();
        $this->assertSame($autre->id, Caisse::payerFacture($f->fresh(), $caisse, 10, today()->toDateString(), null)->categorie_id);

        // Une catégorie de dépense est refusée
        $depense = Categorie::where('sens', 'depense')->value('id');
        $this->post('/admin/parametres', array_merge(Erp::params(), ['categorie_encaissement' => $depense]))->assertSessionHasErrors('categorie_encaissement');
    }

    public function test_un_taux_passe_ne_se_corrige_que_par_l_administrateur_avec_un_motif(): void
    {
        $hier = today()->subDay()->toDateString();
        Taux::create(['date' => $hier, 'usd_cdf' => 2800]);

        $this->actingAs($this->compte('financier'));
        $this->post('/tresorerie/taux', ['date' => today()->toDateString(), 'usd_cdf' => '2 850'])->assertSessionHasNoErrors();
        $this->post('/tresorerie/taux', ['date' => $hier, 'usd_cdf' => '2 900'])->assertSessionHasErrors('date');
        $this->assertEquals(2800, Taux::whereDate('date', $hier)->value('usd_cdf'));

        $this->actingAs($this->compte('admin'));
        $this->post('/tresorerie/taux', ['date' => $hier, 'usd_cdf' => '2 900'])->assertSessionHasErrors('motif');
        $this->post('/tresorerie/taux', ['date' => $hier, 'usd_cdf' => '2 900', 'motif' => 'Taux BCC mal recopié'])->assertSessionHasNoErrors();
        $this->assertEquals(2900, Taux::whereDate('date', $hier)->value('usd_cdf'));
        $this->assertDatabaseHas('journal', ['action' => 'Correction d\'un taux de change passé']);
    }

    public function test_le_statut_d_une_tache_s_enregistre_sans_recharger_la_page(): void
    {
        $this->actingAs($this->compte('admin'));
        $p = Projet::create(['nom' => 'Wifi', 'tiers_id' => Tiers::create(['type' => 'client', 'nom' => 'Hôtel'])->id, 'montant' => 100, 'devise' => 'USD', 'debut' => today(), 'statut' => 'En cours']);
        $avant = $p->taches()->create(['titre' => 'Étude', 'statut' => 'À faire']);
        $apres = $p->taches()->create(['titre' => 'Pose', 'statut' => 'À faire', 'depend_de' => $avant->id]);

        $this->get("/projets/{$p->id}")->assertOk()->assertSee('data-enregistrer', false)->assertDontSee('>OK<', false);
        $this->postJson("/taches/{$avant->id}", ['statut' => 'En cours'])->assertOk()->assertJson(['statut' => 'En cours']);
        $this->postJson("/taches/{$apres->id}", ['statut' => 'En cours'])->assertStatus(422)->assertJsonValidationErrors('statut');
        $this->assertSame('À faire', $apres->fresh()->statut);
    }

    public function test_les_nombres_s_accordent(): void
    {
        $this->assertSame('1 tâche en retard', pluriel(1, 'tâche(s) en retard'));
        $this->assertSame('0 tâche terminée', pluriel(0, 'tâche(s) terminée(s)'));
        $this->assertSame('1 200 factures', pluriel(1200, 'facture(s)'));
    }
}
