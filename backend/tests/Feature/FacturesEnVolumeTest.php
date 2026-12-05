<?php

namespace Tests\Feature;

use App\Models\Compte;
use App\Models\Facture;
use App\Models\Operation;
use App\Models\Tiers;
use App\Models\User;
use App\Support\Caisse;
use App\Support\Vente;
use Database\Seeders\ReferenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Priorité 2 de la revue : montants stockés et filtrés en base, liste professionnelle, avoirs, motif d'annulation. */
class FacturesEnVolumeTest extends TestCase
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

    private function facture(Tiers $client, float $prix, string $devise = 'USD', int $ilYA = 0, int $delai = 30): Facture
    {
        return Vente::facturer(['tiers_id' => $client->id, 'devise' => $devise, 'date' => today()->subDays($ilYA)->toDateString(),
            'echeance' => today()->subDays($ilYA)->addDays($delai)->toDateString()], [['designation' => 'Prestation', 'quantite' => 1, 'prix' => $prix]]);
    }

    public function test_le_montant_encaisse_est_tenu_a_jour_et_les_statuts_se_filtrent_en_base(): void
    {
        $this->actingAs($this->compte('admin'));
        $caisse = Compte::create(['nom' => 'Caisse', 'type' => 'caisse', 'devise' => 'USD', 'solde_initial' => 0]);
        $client = Tiers::create(['type' => 'client', 'nom' => 'Hôtel']);
        $payee = $this->facture($client, 100);
        $partielle = $this->facture($client, 200);
        $retard = $this->facture($client, 300, 'USD', 60);
        $annulee = $this->facture($client, 50);
        $annulee->update(['annulee' => true]);

        Caisse::payerFacture($payee, $caisse, 100, today()->toDateString(), null);
        $op = Caisse::payerFacture($partielle, $caisse, 80, today()->toDateString(), null);
        $this->assertEquals(80, $partielle->fresh()->montant_paye);

        $ids = fn (string $s) => Facture::auStatut($s)->pluck('id')->all();
        $this->assertSame([$payee->id], $ids('Payée'));
        $this->assertSame([$partielle->id], $ids('Partielle'));
        $this->assertSame([$retard->id], $ids('Impayée'));
        $this->assertSame([$retard->id], $ids('En retard'));
        $this->assertSame([$annulee->id], $ids('Annulée'));
        $this->assertEqualsCanonicalizing([$partielle->id, $retard->id], Facture::aEncaisser()->pluck('id')->all());

        // Annuler le paiement remet la facture à encaisser
        Caisse::annuler($op, 'Chèque rejeté');
        $this->assertEquals(0, $partielle->fresh()->montant_paye);
        $this->assertSame('Impayée', $partielle->fresh()->statut());
    }

    public function test_liste_recherche_filtres_totaux_par_devise_et_export(): void
    {
        $this->actingAs($this->compte('financier'));
        $hotel = Tiers::create(['type' => 'client', 'nom' => 'Hôtel Memling']);
        $clinique = Tiers::create(['type' => 'client', 'nom' => 'Clinique Ngaliema']);
        $f1 = $this->facture($hotel, 100);
        $f2 = $this->facture($hotel, 250000, 'CDF');
        $f3 = $this->facture($clinique, 40, 'USD', 90);

        // Les factures en retard figurent aussi dans les notifications : on vérifie la liste elle-même
        $liste = fn (string $url) => $this->get($url)->assertOk()->viewData('factures')->pluck('id')->sort()->values()->all();
        $this->assertSame([$f1->id, $f2->id], $liste('/factures?q=memling'));
        $this->assertSame([$f3->id], $liste('/factures?q=F-'.today()->year.'-0003'));
        $this->assertSame([$f2->id], $liste('/factures?devise=CDF'));
        $this->assertSame([$f3->id], $liste("/factures?client={$clinique->id}&statut=".urlencode('En retard')));
        $this->assertSame([], $liste("/factures?client={$hotel->id}&statut=".urlencode('En retard')));
        $this->assertSame([$f1->id, $f2->id], $liste('/factures?du='.today()->subDays(10)->toDateString()));
        $this->get('/factures')->assertSee('Reste à encaisser · CDF')->assertSee('Reste à encaisser · USD');
        $this->get('/factures?devise=CDF')->assertSee('Reste à encaisser · CDF')->assertDontSee('Reste à encaisser · USD');

        $csv = $this->get('/factures?format=csv&devise=USD')->assertOk()->streamedContent();
        $this->assertStringContainsString('Numéro;Date;Échéance;Client', $csv);
        $this->assertStringContainsString('Clinique Ngaliema', $csv);
        $this->assertStringNotContainsString('250000', $csv);
    }

    public function test_un_avoir_reduit_la_facture_et_le_trop_percu_se_rembourse(): void
    {
        $admin = $this->compte('admin');
        $this->actingAs($this->compte('financier'));
        $caisse = Compte::create(['nom' => 'Caisse', 'type' => 'caisse', 'devise' => 'USD', 'solde_initial' => 0]);
        $client = Tiers::create(['type' => 'client', 'nom' => 'Hôtel']);
        $f = $this->facture($client, 500);
        Caisse::payerFacture($f, $caisse, 500, today()->toDateString(), null);

        // Avoir : motif obligatoire, montant plafonné au montant dû
        $this->post("/factures/{$f->id}/avoirs", ['montant' => '120', 'date' => today()->toDateString()])->assertSessionHasErrors('motif');
        $this->post("/factures/{$f->id}/avoirs", ['montant' => '600', 'motif' => 'Remise', 'date' => today()->toDateString()])->assertSessionHasErrors('montant');
        $this->post("/factures/{$f->id}/avoirs", ['montant' => '120', 'motif' => 'Deux jours non prestés', 'date' => today()->toDateString()])->assertSessionHasNoErrors();
        $f->refresh();
        $avoir = $f->avoirs()->first();
        $this->assertSame('AV-'.today()->year.'-0001', $avoir->numero);
        $this->assertEquals(380, $f->net());
        $this->assertEquals(120, $f->tropPercu());
        $this->get("/factures/{$f->id}")->assertSee('Rembourser le trop-perçu')->assertSee($avoir->numero);
        $this->get("/avoirs/{$avoir->id}/pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');

        // Remboursement : pas plus que le trop-perçu, puis sortie de caisse rattachée à la facture
        $this->post("/factures/{$f->id}/remboursements", ['compte_id' => $caisse->id, 'montant' => '150', 'date' => today()->toDateString()])->assertSessionHasErrors('montant');
        $this->post("/factures/{$f->id}/remboursements", ['compte_id' => $caisse->id, 'montant' => '120', 'date' => today()->toDateString()])->assertSessionHasNoErrors();
        $f->refresh();
        $this->assertEquals(380, $f->paye());
        $this->assertEquals(0, $f->tropPercu());
        $this->assertSame('Payée', $f->statut());
        $this->assertEquals(380, $caisse->solde());
        $this->assertSame(-120.0, (float) Operation::where('sens', 'sortie')->value('montant_facture'));

        // Annuler l'avoir (administrateur, motif) : le client redoit 120
        $this->post("/avoirs/{$avoir->id}/annuler", ['motif' => 'Erreur'])->assertForbidden();
        $this->actingAs($admin)->post("/avoirs/{$avoir->id}/annuler")->assertSessionHasErrors('motif');
        $this->post("/avoirs/{$avoir->id}/annuler", ['motif' => 'Avoir émis par erreur'])->assertSessionHasNoErrors();
        $this->assertEquals(120, $f->fresh()->reste());
        $this->assertSame('Partielle', $f->fresh()->statut());
    }

    public function test_un_avoir_total_solde_une_facture_impayee(): void
    {
        $this->actingAs($this->compte('financier'));
        $f = $this->facture(Tiers::create(['type' => 'client', 'nom' => 'Hôtel']), 200);
        $this->post("/factures/{$f->id}/avoirs", ['montant' => '200', 'motif' => 'Prestation annulée par le client', 'date' => today()->toDateString()])->assertSessionHasNoErrors();
        $this->assertSame('Soldée par avoir', $f->fresh()->statut());
        $this->assertSame([$f->id], Facture::auStatut('Soldée par avoir')->pluck('id')->all());
        $this->assertSame(0, Facture::aEncaisser()->count());
    }

    public function test_l_annulation_d_une_facture_exige_un_motif_conserve(): void
    {
        $this->actingAs($this->compte('admin'));
        $caisse = Compte::create(['nom' => 'Caisse', 'type' => 'caisse', 'devise' => 'USD', 'solde_initial' => 0]);
        $client = Tiers::create(['type' => 'client', 'nom' => 'Hôtel']);
        $f = $this->facture($client, 100);

        $this->post("/factures/{$f->id}/annuler")->assertSessionHasErrors('motif');
        $this->assertFalse($f->fresh()->annulee);
        $this->post("/factures/{$f->id}/annuler", ['motif' => 'Émise en double'])->assertSessionHasNoErrors();
        $this->assertSame('Émise en double', $f->fresh()->motif_annulation);
        $this->get("/factures/{$f->id}")->assertSee('Motif : Émise en double');

        // Facture payée : refus lisible (plus d'erreur 422 brute), on oriente vers l'avoir
        $g = $this->facture($client, 100);
        Caisse::payerFacture($g, $caisse, 10, today()->toDateString(), null);
        $this->post("/factures/{$g->id}/annuler", ['motif' => 'Erreur'])->assertSessionHasErrors('motif');
        $this->assertFalse($g->fresh()->annulee);
    }
}
