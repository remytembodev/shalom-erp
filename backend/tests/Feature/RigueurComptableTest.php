<?php

namespace Tests\Feature;

use App\Models\Categorie;
use App\Models\Cloture;
use App\Models\Compte;
use App\Models\Facture;
use App\Models\Operation;
use App\Models\Tiers;
use App\Models\User;
use App\Support\Caisse;
use App\Support\Erp;
use App\Support\Vente;
use Database\Seeders\ReferenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** Priorité 1 de la revue : montants lus sans erreur, clôture de caisse bloquante, numérotation sûre. */
class RigueurComptableTest extends TestCase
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

    private function entree(Compte $c, string $date, $montant = '100'): TestResponse
    {
        return $this->post('/tresorerie/operations', ['date' => $date, 'compte_id' => $c->id, 'sens' => 'entree', 'montant' => $montant,
            'categorie_id' => Categorie::where('sens', 'recette')->value('id'), 'libelle' => 'Vente comptoir']);
    }

    public function test_un_montant_ambigu_est_refuse_et_un_montant_avec_milliers_est_bien_lu(): void
    {
        $this->actingAs($this->compte('financier'));
        $caisse = Compte::create(['nom' => 'Caisse', 'type' => 'caisse', 'devise' => 'USD', 'solde_initial' => 0]);

        $this->entree($caisse, today()->toDateString(), '1.500')->assertSessionHasErrors('montant');
        $this->assertSame(0, Operation::count());

        $this->entree($caisse, today()->toDateString(), '1.500,00')->assertSessionHasNoErrors();
        $this->assertEquals(1500, $caisse->solde());

        // Le taux de change aussi : « 2.850 » n'est ni 2,85 ni 2850 sans confirmation
        $this->post('/tresorerie/taux', ['date' => today()->toDateString(), 'usd_cdf' => '2.850'])->assertSessionHasErrors('usd_cdf');
    }

    public function test_une_journee_cloturee_ne_peut_plus_recevoir_d_ecriture(): void
    {
        $admin = $this->compte('admin');
        $this->actingAs($this->compte('financier'));
        $caisse = Compte::create(['nom' => 'Caisse', 'type' => 'caisse', 'devise' => 'USD', 'solde_initial' => 0]);
        $hier = today()->subDay()->toDateString();
        $avantHier = today()->subDays(2)->toDateString();

        $this->entree($caisse, $avantHier)->assertSessionHasNoErrors();
        $this->post('/tresorerie/clotures', ['compte_id' => $caisse->id, 'date' => $hier, 'compte_reel' => '100'])->assertSessionHasNoErrors();
        $cloture = Cloture::firstOrFail();

        // Écriture datée du jour clôturé ou d'avant : refusée, le solde compté ne bouge pas
        $this->entree($caisse, $hier)->assertSessionHasErrors('date');
        $this->entree($caisse, $avantHier)->assertSessionHasErrors('date');
        $this->assertEquals(100, $caisse->solde($hier));
        // Aujourd'hui (jour ouvert) : acceptée
        $this->entree($caisse, today()->toDateString())->assertSessionHasNoErrors();

        // Pas de nouvelle clôture à une date déjà close
        $this->post('/tresorerie/clotures', ['compte_id' => $caisse->id, 'date' => $avantHier, 'compte_reel' => '100'])->assertSessionHasErrors('date');

        // L'administrateur rouvre la journée (motif tracé), corrige, puis ne peut pas refiger un solde devenu faux
        $this->actingAs($admin)->post("/tresorerie/clotures/{$cloture->id}/annuler", ['motif' => 'Recette oubliée'])->assertSessionHasNoErrors();
        $this->entree($caisse, $hier, '20')->assertSessionHasNoErrors();
        $this->post("/tresorerie/clotures/{$cloture->id}/annuler")->assertSessionHasErrors('motif');
        $this->assertTrue($cloture->fresh()->annulee);
    }

    public function test_l_annulation_d_une_ecriture_respecte_aussi_la_cloture_du_jour(): void
    {
        $this->actingAs($this->compte('admin'));
        $caisse = Compte::create(['nom' => 'Caisse', 'type' => 'caisse', 'devise' => 'USD', 'solde_initial' => 0]);
        $op = Caisse::enregistrer(['compte_id' => $caisse->id, 'sens' => 'entree', 'montant' => 50, 'date' => today()->toDateString(), 'libelle' => 'Test']);
        Cloture::create(['compte_id' => $caisse->id, 'date' => today(), 'theorique' => 50, 'compte_reel' => 50, 'ecart' => 0]);

        $this->expectException(ValidationException::class);
        Caisse::annuler($op, 'Erreur');
    }

    public function test_la_numerotation_est_continue_suit_l_annee_du_document_et_ne_laisse_pas_de_trou(): void
    {
        $annee = today()->year;
        $this->assertSame("F-$annee-0001", Erp::numero('F'));
        $this->assertSame("F-$annee-0002", Erp::numero('F'));
        $this->assertSame('F-2025-0001', Erp::numero('F', '2025-12-31'));

        // Création échouée : le numéro n'est pas consommé
        try {
            DB::transaction(function () {
                Erp::numero('F');
                throw new \RuntimeException('échec de la création');
            });
        } catch (\RuntimeException) {
        }
        $this->assertSame("F-$annee-0003", Erp::numero('F'));

        // Une facture prend l'année de sa date
        $client = Tiers::create(['nom' => 'Client', 'type' => 'client']);
        $f = Vente::facturer(['tiers_id' => $client->id, 'devise' => 'USD', 'date' => '2025-12-30'], [['designation' => 'Pose', 'quantite' => 1, 'prix' => 10]]);
        $this->assertSame('F-2025-0002', $f->numero);
        $this->assertSame(1, Facture::where('numero', $f->numero)->count());
    }
}
