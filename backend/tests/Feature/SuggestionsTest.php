<?php

namespace Tests\Feature;

use App\Mail\MessageErp;
use App\Models\Categorie;
use App\Models\Compte;
use App\Models\Demande;
use App\Models\Operation;
use App\Models\Opportunite;
use App\Models\Projet;
use App\Models\Tiers;
use App\Models\User;
use App\Support\Caisse;
use App\Support\DeuxFacteurs;
use App\Support\TableauDeBord;
use Database\Seeders\ReferenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SuggestionsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        ReferenceSeeder::semer();
    }

    private function user(string $role, ?string $email = null): User
    {
        $u = User::create(['name' => ucfirst($role), 'email' => $email ?? "$role@test.cd", 'password' => 'motdepasse1', 'role' => $role]);
        if (DeuxFacteurs::obligatoire($u)) {
            $u->forceFill(['deux_facteurs_secret' => encrypt('JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP'), 'deux_facteurs_actif_le' => now()])->save();
        }

        return $u->fresh();
    }

    public function test_filtre_de_periode_du_tableau_de_bord(): void
    {
        $this->travelTo(Carbon::parse('2026-11-14 10:00'));
        $financier = $this->user('financier');
        $this->actingAs($financier);
        $caisse = Compte::create(['nom' => 'Caisse', 'type' => 'caisse', 'devise' => 'USD', 'solde_initial' => 0]);
        $cat = Categorie::first()->id;
        Caisse::enregistrer(['compte_id' => $caisse->id, 'sens' => 'entree', 'montant' => 100, 'date' => '2026-11-03', 'categorie_id' => $cat, 'libelle' => 'Novembre']);
        Caisse::enregistrer(['compte_id' => $caisse->id, 'sens' => 'entree', 'montant' => 40, 'date' => '2026-10-20', 'categorie_id' => $cat, 'libelle' => 'Octobre']);
        Caisse::enregistrer(['compte_id' => $caisse->id, 'sens' => 'entree', 'montant' => 7, 'date' => '2026-02-10', 'categorie_id' => $cat, 'libelle' => 'Février']);

        $mois = TableauDeBord::pour($financier, 'mois')['tresorerie'];
        $this->assertEquals(100, $mois['entrees_mois']);
        $this->assertEquals(40, $mois['entrees_mois_prec']);
        $this->assertEquals(140, TableauDeBord::pour($financier, 'trimestre')['tresorerie']['entrees_mois']);
        $this->assertEquals(147, TableauDeBord::pour($financier, 'annee')['tresorerie']['entrees_mois']);
        $this->assertEquals(100, TableauDeBord::pour($financier, 'nimportequoi')['tresorerie']['entrees_mois']);

        $this->get('/?periode=annee')->assertOk()->assertSee('Encaissé · année')->assertSee('147,00');
        $token = $this->postJson('/api/connexion', ['email' => 'financier@test.cd', 'password' => 'motdepasse1', 'code' => DeuxFacteurs::code('JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP', intdiv(time(), 30))])->json('token');
        $this->getJson('/api/tableau-de-bord?periode=trimestre', ['Authorization' => "Bearer $token"])->assertOk()->assertJsonPath('periode', 'trimestre')->assertJsonPath('tresorerie.entrees_mois', 140);
    }

    public function test_glisser_deposer_du_pipeline(): void
    {
        $a = $this->user('commercial');
        $b = $this->user('commercial', 'b@test.cd');
        $t = Tiers::create(['nom' => 'Client A', 'commercial_id' => $a->id]);
        $o = Opportunite::create(['tiers_id' => $t->id, 'titre' => 'Caméras', 'montant' => 900, 'commercial_id' => $a->id]);

        $this->actingAs($a)->get('/pipeline')->assertOk()->assertSee('data-opportunite="'.$o->id.'"', false)->assertSee('data-etape="Négociation"', false);
        $this->postJson("/opportunites/{$o->id}/etape", ['etape' => 'Négociation'])->assertOk()->assertJsonPath('ok', true);
        $this->assertSame('Négociation', $o->fresh()->etape);
        $this->postJson("/opportunites/{$o->id}/etape", ['etape' => 'Perdu'])->assertStatus(422)->assertJsonValidationErrors('motif_perte');
        $this->postJson("/opportunites/{$o->id}/etape", ['etape' => 'Gagné'])->assertOk()->assertJsonStructure(['projet_id']);
        $this->assertSame('client', $t->fresh()->type);
        $this->assertSame(1, Projet::count());

        // Un autre commercial ne peut ni déplacer la carte ni la voir déplaçable
        $this->actingAs($b)->get('/pipeline')->assertDontSee('data-opportunite="'.$o->id.'"', false);
        $this->postJson("/opportunites/{$o->id}/etape", ['etape' => 'Contacté'])->assertForbidden();
    }

    public function test_justificatif_et_motif_de_rejet_des_demandes(): void
    {
        Storage::fake('local');
        Mail::fake();
        $chef = $this->user('chef_projet');
        $direction = $this->user('direction');
        $financier = $this->user('financier');
        $commercial = $this->user('commercial');
        $p = Projet::create(['nom' => 'Chantier', 'chef_id' => $chef->id, 'statut' => 'En cours']);

        // Mobile : envoi avec la photo du devis
        $token = $this->postJson('/api/connexion', ['email' => 'chef_projet@test.cd', 'password' => 'motdepasse1'])->json('token');
        $this->post('/api/demandes', ['montant' => '650', 'devise' => 'USD', 'motif' => 'Nacelle', 'projet_id' => $p->id, 'justificatif' => UploadedFile::fake()->image('devis.jpg', 800, 600)],
            ['Authorization' => "Bearer $token", 'Accept' => 'application/json'])->assertCreated()->assertJsonPath('justificatif', true);
        $this->post('/api/demandes', ['montant' => '10', 'devise' => 'USD', 'motif' => 'Mauvais fichier', 'justificatif' => UploadedFile::fake()->create('virus.exe', 10)],
            ['Authorization' => "Bearer $token", 'Accept' => 'application/json'])->assertStatus(422);
        $d = Demande::firstOrFail();
        Storage::disk('local')->assertExists($d->justificatif);

        // Web : la direction voit le justificatif et rejette avec un motif, transmis au demandeur
        $this->app['auth']->forgetGuards();
        $this->actingAs($direction)->get('/demandes')->assertSee('/demandes/'.$d->id.'/justificatif', false);
        $this->get("/demandes/{$d->id}/justificatif")->assertOk();
        $this->post("/demandes/{$d->id}/decision", ['decision' => 'Rejetée', 'motif_rejet' => 'Louer à la journée plutôt qu\'à la semaine'])->assertRedirect();
        $this->assertSame('Rejetée', $d->fresh()->statut);
        Mail::assertSent(MessageErp::class, fn ($m) => $m->hasTo('chef_projet@test.cd') && str_contains($m->intro, 'Louer à la journée'));
        $this->get('/demandes')->assertSee('Rejet : Louer à la journée', false);

        // Personne d'autre que le demandeur, la direction et la finance n'y a accès
        $this->actingAs($commercial)->get("/demandes/{$d->id}/justificatif")->assertForbidden();

        // Une demande approuvée puis décaissée garde son justificatif sur l'écriture de trésorerie
        $this->actingAs($chef)->post('/demandes', ['montant' => '50', 'devise' => 'USD', 'motif' => 'Vis', 'justificatif' => UploadedFile::fake()->image('recu.png')])->assertRedirect();
        $d2 = Demande::latest('id')->first();
        $this->assertSame('Approuvée', $d2->statut);
        $compte = Compte::create(['nom' => 'Caisse', 'type' => 'caisse', 'devise' => 'USD', 'solde_initial' => 500]);
        $this->actingAs($financier)->post("/demandes/{$d2->id}/payer", ['compte_id' => $compte->id])->assertRedirect();
        $this->assertSame($d2->justificatif, Operation::find($d2->fresh()->operation_id)->justificatif);
    }
}
