<?php

namespace Tests\Feature;

use App\Models\Compte;
use App\Models\Demande;
use App\Models\Opportunite;
use App\Models\Tiers;
use App\Models\User;
use App\Support\DeuxFacteurs;
use App\Support\Vente;
use Database\Seeders\ReferenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ApiBureauTest extends TestCase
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

    public function test_pipeline_notifications_et_fiche_depuis_le_mobile(): void
    {
        $commercial = $this->user('commercial');
        $autre = $this->user('commercial', '2');
        $t = Tiers::create(['type' => 'prospect', 'nom' => 'Clinique', 'commercial_id' => $commercial->id]);
        $t2 = Tiers::create(['type' => 'prospect', 'nom' => 'Pharmacie', 'commercial_id' => $autre->id]);
        $o = Opportunite::create(['tiers_id' => $t->id, 'commercial_id' => $commercial->id, 'titre' => 'Caméras', 'montant' => 1200, 'devise' => 'USD', 'probabilite' => 50, 'etape' => 'Nouveau']);
        $o2 = Opportunite::create(['tiers_id' => $t2->id, 'commercial_id' => $autre->id, 'titre' => 'Alarme', 'montant' => 900, 'devise' => 'USD', 'probabilite' => 50, 'etape' => 'Nouveau']);
        $t->relances()->create(['libelle' => 'Rappeler', 'echeance' => today()->subDay(), 'user_id' => $commercial->id]);

        Sanctum::actingAs($commercial);
        $this->getJson('/api/notifications')->assertOk()->assertJsonPath('0.groupe', 'Relances')->assertJsonPath('0.cible', ['nom' => 'prospect', 'id' => $t->id]);
        $nouveau = collect($this->getJson('/api/pipeline')->assertOk()->json('etapes'))->firstWhere('etape', 'Nouveau');
        $this->assertSame(['Caméras'], array_column($nouveau['opportunites'], 'titre')); // pas l'affaire de l'autre commercial
        $this->getJson("/api/opportunites/{$o2->id}")->assertForbidden();
        $this->postJson("/api/opportunites/{$o->id}/etape", ['etape' => 'Perdu'])->assertStatus(422)->assertJsonValidationErrors('motif_perte');
        $this->postJson("/api/opportunites/{$o->id}/etape", ['etape' => 'Négociation'])->assertOk()->assertJsonPath('etape', 'Négociation');
        $this->postJson("/api/opportunites/{$o->id}/etape", ['etape' => 'Gagné'])->assertOk()->assertJsonPath('etape', 'Gagné');
        $this->assertSame('client', $t->fresh()->type);
        $this->postJson("/api/opportunites/{$o2->id}/etape", ['etape' => 'Contacté'])->assertForbidden();

        $this->postJson("/api/prospects/{$t->id}", ['type' => 'client', 'nom' => 'Clinique Sainte-Anne', 'telephone' => '0810000102', 'email' => 'Contact@Clinique.cd'])
            ->assertOk()->assertJsonPath('message', 'Fiche mise à jour.');
        $this->assertSame('contact@clinique.cd', $t->fresh()->email);
        $this->postJson("/api/prospects/{$t2->id}", ['type' => 'client', 'nom' => 'Piraté'])->assertForbidden();
        $this->getJson('/api/factures')->assertForbidden();
    }

    public function test_factures_et_decaissement_depuis_le_mobile(): void
    {
        $financier = $this->user('financier');
        $financier2 = $this->user('financier', '2');
        $chef = $this->user('chef_projet');
        $caisse = Compte::create(['nom' => 'Caisse', 'type' => 'caisse', 'devise' => 'USD', 'solde_initial' => 500]);
        $client = Tiers::create(['type' => 'client', 'nom' => 'Hôtel']);
        $f = Vente::facturer(['tiers_id' => $client->id, 'devise' => 'USD', 'date' => today()->subDays(40)->toDateString(), 'echeance' => today()->subDays(10)->toDateString()],
            [['designation' => 'Maintenance', 'quantite' => 1, 'prix' => 300]]);

        Sanctum::actingAs($financier);
        $this->getJson('/api/factures?vue=retard')->assertOk()->assertJsonPath('0.numero', $f->numero)->assertJsonPath('0.retard', true);
        $this->getJson("/api/factures/{$f->id}")->assertOk()->assertJsonPath('encaissable', true)->assertJsonPath('lignes.0.designation', 'Maintenance');
        $this->postJson("/api/factures/{$f->id}/paiements", ['compte_id' => $caisse->id, 'montant' => '999'])->assertStatus(422);
        $this->postJson("/api/factures/{$f->id}/paiements", ['compte_id' => $caisse->id, 'montant' => '120,50', 'mode' => 'Espèces'])->assertOk()->assertJsonPath('statut', 'Partielle');
        $this->assertEquals(179.5, $f->fresh()->reste());
        $this->getJson('/api/comptes')->assertOk()->assertJsonPath('0.solde', 620.5);

        // Décaissement : séparation des tâches respectée sur le mobile aussi
        Sanctum::actingAs($chef);
        $this->postJson('/api/demandes', ['montant' => 40, 'devise' => 'USD', 'motif' => 'Vis'])->assertCreated();
        $dem = Demande::firstOrFail();
        Sanctum::actingAs($financier);
        $this->assertTrue(collect($this->getJson('/api/demandes')->json())->firstWhere('id', $dem->id)['decaissable']);
        $this->postJson("/api/demandes/{$dem->id}/payer", ['compte_id' => $caisse->id])->assertOk()->assertJsonPath('statut', 'Payée');
        $this->postJson('/api/demandes', ['montant' => 20, 'devise' => 'USD', 'motif' => 'Carburant'])->assertCreated();
        $sienne = Demande::orderByDesc('id')->first();
        $this->assertSame('En attente', $sienne->statut);
        $sienne->update(['statut' => 'Approuvée', 'valideur_id' => $this->user('direction')->id]);
        $ligne = collect($this->getJson('/api/demandes')->json())->firstWhere('id', $sienne->id);
        $this->assertFalse($ligne['decaissable']);
        $this->assertStringContainsString('une autre personne habilitée', $ligne['refus_decaissement']);
        $this->postJson("/api/demandes/{$sienne->id}/payer", ['compte_id' => $caisse->id])->assertStatus(422);
        Sanctum::actingAs($financier2);
        $this->postJson("/api/demandes/{$sienne->id}/payer", ['compte_id' => $caisse->id])->assertOk();
        Sanctum::actingAs($chef);
        $this->getJson('/api/factures')->assertForbidden();
    }
}
