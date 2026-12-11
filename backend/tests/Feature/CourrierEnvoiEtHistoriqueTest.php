<?php

namespace Tests\Feature;

use App\Models\Courrier;
use App\Models\Devis;
use App\Models\Facture;
use App\Models\Tiers;
use App\Models\User;
use App\Support\DeuxFacteurs;
use App\Support\Erp;
use App\Support\Historique;
use App\Support\Notifications;
use Database\Seeders\ReferenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Courrier envoyé : déjà parti (date d'envoi) ou à envoyer (accusé de réception obligatoire), accusé de réception ;
 * historique complet de la fiche prospect / client (courriers, devis, factures), selon les droits de chacun.
 */
class CourrierEnvoiEtHistoriqueTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        ReferenceSeeder::semer();
        Storage::fake();
    }

    private function user(string $role, string $suffixe = ''): User
    {
        $u = User::create(['name' => ucfirst($role).' Test'.$suffixe, 'email' => "$role$suffixe@test.cd", 'password' => 'motdepasse1', 'role' => $role]);
        if (DeuxFacteurs::obligatoire($u)) {
            $u->forceFill(['deux_facteurs_secret' => encrypt('JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP'), 'deux_facteurs_actif_le' => now()])->save();
        }

        return $u->fresh();
    }

    public function test_courrier_deja_parti_ou_a_envoyer(): void
    {
        $secretaire = $this->user('secretariat');
        $client = Tiers::create(['type' => 'client', 'nom' => 'Port de Matadi']);

        // Déjà parti il y a 3 jours, sans accusé demandé
        $this->actingAs($secretaire)->post('/courriers', ['sens' => 'sortant', 'statut' => 'Envoyé', 'date' => today()->subDays(3)->toDateString(),
            'tiers_id' => $client->id, 'objet' => 'Offre technique', 'type' => 'Lettre'])->assertRedirect();
        $parti = Courrier::where('objet', 'Offre technique')->firstOrFail();
        $this->assertSame(today()->subDays(3)->toDateString(), $parti->envoye_le->toDateString());
        $this->assertFalse($parti->accuse_requis);
        $this->assertFalse($parti->accuseAttendu());

        // Déjà parti, accusé attendu
        $this->post('/courriers', ['sens' => 'sortant', 'statut' => 'Envoyé', 'date' => today()->toDateString(), 'accuse_requis' => 1,
            'tiers_id' => $client->id, 'objet' => 'Facture de novembre', 'type' => 'Facture'])->assertRedirect();
        $this->assertTrue(Courrier::where('objet', 'Facture de novembre')->firstOrFail()->accuseAttendu());

        // Un courrier déjà parti exige sa date d'envoi
        $this->post('/courriers', ['sens' => 'sortant', 'statut' => 'Envoyé', 'correspondant' => 'Mairie', 'objet' => 'Sans date', 'type' => 'Lettre'])
            ->assertSessionHasErrors('date');

        // À envoyer : inscrit à la date du jour, accusé de réception exigé (même si on ne l'a pas coché)
        $this->post('/courriers', ['sens' => 'sortant', 'statut' => 'À envoyer', 'accuse_requis' => 0, 'tiers_id' => $client->id,
            'objet' => 'Contrat de maintenance', 'type' => 'Contrat', 'echeance' => today()->addDays(2)->toDateString()])->assertRedirect();
        $aEnvoyer = Courrier::where('objet', 'Contrat de maintenance')->firstOrFail();
        $this->assertSame(today()->toDateString(), $aEnvoyer->date->toDateString());
        $this->assertNull($aEnvoyer->envoye_le);
        $this->assertTrue($aEnvoyer->accuse_requis);
        $this->assertFalse($aEnvoyer->accuseAttendu(), "Pas encore parti : l'accusé n'est pas encore attendu");

        // L'accusé ne s'enregistre pas avant l'envoi
        $this->post("/courriers/{$aEnvoyer->id}/accuse", ['accuse_le' => today()->toDateString()])->assertSessionHasErrors('accuse_le');

        // Départ : date d'envoi indiquée
        $this->post("/courriers/{$aEnvoyer->id}", ['statut' => 'Envoyé', 'envoye_le' => today()->subDay()->toDateString(), 'priorite' => 'Normale'])->assertRedirect();
        $aEnvoyer->refresh();
        $this->assertSame('Envoyé', $aEnvoyer->statut);
        $this->assertSame(today()->subDay()->toDateString(), $aEnvoyer->envoye_le->toDateString());
        $this->assertTrue($aEnvoyer->accuseAttendu());

        // Vue « Accusés de réception attendus » du registre
        $this->get('/courriers?vue=accuses')->assertOk()->assertSee('Contrat de maintenance')->assertSee('Facture de novembre')->assertDontSee('Offre technique');
        $this->assertSame(2, Courrier::accusesAttendus()->count());
    }

    public function test_accuse_de_reception_et_decharge(): void
    {
        $secretaire = $this->user('secretariat');
        $commercial = $this->user('commercial');
        $c = Courrier::create(['numero' => 'CS-2026-0001', 'sens' => 'sortant', 'date' => today()->subDays(5), 'envoye_le' => today()->subDays(5),
            'correspondant' => 'Mairie de Matadi', 'objet' => 'Demande d\'autorisation', 'type' => 'Courrier officiel', 'priorite' => 'Normale',
            'statut' => 'Envoyé', 'accuse_requis' => true, 'user_id' => $secretaire->id]);

        // La réception ne peut pas précéder l'envoi
        $this->actingAs($secretaire)->post("/courriers/{$c->id}/accuse", ['accuse_le' => today()->subDays(6)->toDateString()])->assertSessionHasErrors('accuse_le');

        $this->post("/courriers/{$c->id}/accuse", ['accuse_le' => today()->subDays(2)->toDateString(), 'accuse_par' => 'M. Kabongo',
            'fichier' => UploadedFile::fake()->image('decharge.jpg')])->assertRedirect()->assertSessionHasNoErrors();
        $c->refresh();
        $this->assertSame(today()->subDays(2)->toDateString(), $c->accuse_le->toDateString());
        $this->assertSame('M. Kabongo', $c->accuse_par);
        $this->assertFalse($c->accuseAttendu());
        $this->assertStringContainsString('M. Kabongo', $c->etatAccuse());
        $this->assertSame('accuse', $c->annotations()->latest('id')->value('type'));
        Storage::assertExists($c->accuse_fichier);

        $this->get("/courriers/{$c->id}")->assertOk()->assertSee('Accusé de réception')->assertSee('M. Kabongo');
        $this->get("/courriers/{$c->id}/accuse")->assertOk();
        // Un collègue qui ne voit pas le courrier ne voit pas non plus sa décharge
        $this->actingAs($commercial)->get("/courriers/{$c->id}/accuse")->assertNotFound();

        // Une fois la réception confirmée, le courrier ne revient pas en « À envoyer »
        $this->actingAs($secretaire)->post("/courriers/{$c->id}", ['statut' => 'À envoyer', 'priorite' => 'Normale'])->assertSessionHasErrors('statut');
        // L'accusé ne concerne pas un courrier reçu
        $recu = Courrier::create(['numero' => 'CE-2026-0001', 'sens' => 'entrant', 'date' => today(), 'correspondant' => 'X', 'objet' => 'Reçu',
            'type' => 'Lettre', 'priorite' => 'Normale', 'statut' => 'À traiter', 'user_id' => $secretaire->id]);
        $this->post("/courriers/{$recu->id}/accuse", ['accuse_le' => today()->toDateString()])->assertSessionHasErrors('accuse_le');
    }

    public function test_historique_de_la_fiche_selon_les_droits(): void
    {
        $direction = $this->user('direction');
        $commercial = $this->user('commercial');
        $client = Tiers::create(['type' => 'client', 'nom' => 'Brasimba', 'commercial_id' => $commercial->id]);
        $client->interactions()->create(['type' => 'Appel', 'date' => today()->subDays(10), 'compte_rendu' => 'Premier appel', 'user_id' => $commercial->id]);
        Courrier::create(['numero' => 'CS-2026-0001', 'sens' => 'sortant', 'date' => today()->subDays(4), 'envoye_le' => today()->subDays(4), 'tiers_id' => $client->id,
            'objet' => 'Envoi de notre offre', 'type' => 'Lettre', 'priorite' => 'Normale', 'statut' => 'Envoyé', 'accuse_requis' => true, 'user_id' => $direction->id]);
        Courrier::create(['numero' => 'CS-2026-0002', 'sens' => 'sortant', 'date' => today()->subDays(3), 'envoye_le' => today()->subDays(3), 'tiers_id' => $client->id,
            'objet' => 'Note confidentielle', 'type' => 'Lettre', 'priorite' => 'Normale', 'statut' => 'Envoyé', 'confidentiel' => true, 'user_id' => $direction->id]);
        $devis = Devis::create(['numero' => 'DV-2026-0007', 'tiers_id' => $client->id, 'date' => today()->subDays(6), 'devise' => 'USD', 'total' => 4200, 'statut' => 'Envoyé']);
        $facture = Facture::create(['numero' => 'FA-2026-0009', 'tiers_id' => $client->id, 'date' => today()->subDay(), 'echeance' => today()->addDays(30), 'devise' => 'USD', 'total' => 4200]);
        $this->actingAs($direction);
        Erp::journal('Envoi par e-mail : Devis DV-2026-0007', 'devis', $devis->id, 'achats@brasimba.cd');

        // Direction : tout, du plus récent au plus ancien
        $h = Historique::pour($client, $direction);
        $this->assertSame(['FA-2026-0009', 'CS-2026-0002', 'CS-2026-0001'], $h->where('genre', '!=', 'echange')
            ->map(fn ($e) => preg_match('/(FA|CS)-\d{4}-\d{4}/', $e['titre'].' '.$e['detail'], $m) ? $m[0] : null)->filter()->take(3)->values()->all());
        $this->get("/prospects/{$client->id}")->assertOk()
            ->assertSee('Premier appel')->assertSee('Envoi de notre offre')->assertSee('Accusé attendu')->assertSee('Note confidentielle')
            ->assertSee('Devis DV-2026-0007')->assertSee('Facture FA-2026-0009')->assertSee('envoyé par e-mail')->assertSee('achats@brasimba.cd');
        $this->get("/prospects/{$client->id}?fil=courrier")->assertOk()->assertSee('Envoi de notre offre')->assertDontSee('Premier appel');

        // Commercial : ni factures (pas de droit Trésorerie) ni courrier confidentiel ; le courrier normal n'est visible
        // que si ses droits sur le registre le permettent (lecture : seulement ses courriers ou ceux de son service)
        $this->actingAs($commercial)->get("/prospects/{$client->id}")->assertOk()
            ->assertSee('Premier appel')->assertSee('Devis DV-2026-0007')
            ->assertDontSee('FA-2026-0009')->assertDontSee('Note confidentielle');

        // Raccourci depuis la fiche : le panneau du registre s'ouvre avec la fiche déjà choisie
        $this->actingAs($direction)->get("/courriers?nouveau=sortant&tiers={$client->id}")->assertOk()->assertSee('Brasimba');

        // Application mobile : mêmes éléments dans « documents »
        Sanctum::actingAs($direction);
        $docs = $this->getJson("/api/prospects/{$client->id}")->assertOk()->json('documents');
        $this->assertContains('Facture FA-2026-0009', array_column($docs, 'titre'));
        $this->assertNotNull(collect($docs)->firstWhere('genre', 'courrier')['courrier_id']);
    }

    public function test_api_mobile_envoi_et_accuse(): void
    {
        $secretaire = $this->user('secretariat');
        $client = Tiers::create(['type' => 'prospect', 'nom' => 'Hôpital de Kinkanda']);
        Sanctum::actingAs($secretaire);

        $c = $this->postJson('/api/courriers', ['sens' => 'sortant', 'statut' => 'À envoyer', 'tiers_id' => $client->id, 'objet' => 'Proposition', 'type' => 'Devis'])
            ->assertCreated()->json();
        $this->assertNull($c['envoye_le']);
        $this->getJson("/api/courriers/{$c['id']}")->assertOk()->assertJson(['accuse_requis' => true, 'accusable' => false]);

        $this->postJson("/api/courriers/{$c['id']}/suivi", ['statut' => 'Envoyé', 'envoye_le' => today()->toDateString()])->assertOk()
            ->assertJson(['statut' => 'Envoyé', 'accuse_attendu' => true, 'accusable' => true]);
        $this->getJson('/api/courriers?vue=accuses')->assertOk()->assertJsonPath('courriers.0.id', $c['id']);

        $this->post("/api/courriers/{$c['id']}/accuse", ['accuse_le' => today()->toDateString(), 'accuse_par' => 'Dr Mbuyi',
            'justificatif' => UploadedFile::fake()->image('decharge.jpg')], ['Accept' => 'application/json'])->assertOk()
            ->assertJson(['accuse_attendu' => false, 'decharge' => true])->assertJsonPath('decharge_image', "/courriers/{$c['id']}/decharge");
        $this->get("/api/courriers/{$c['id']}/decharge")->assertOk();
    }

    public function test_accuse_non_revenu_apres_15_jours_rappele(): void
    {
        $secretaire = $this->user('secretariat');
        $commercial = $this->user('commercial');
        $base = ['sens' => 'sortant', 'correspondant' => 'Mairie de Matadi', 'type' => 'Lettre', 'priorite' => 'Normale',
            'statut' => 'Envoyé', 'accuse_requis' => true, 'user_id' => $secretaire->id];
        $ancien = Courrier::create($base + ['numero' => 'CS-2026-0001', 'objet' => 'Ancien', 'date' => today()->subDays(16), 'envoye_le' => today()->subDays(16)]);
        Courrier::create($base + ['numero' => 'CS-2026-0002', 'objet' => 'Récent', 'date' => today()->subDays(10), 'envoye_le' => today()->subDays(10)]);
        Courrier::create($base + ['numero' => 'CS-2026-0003', 'objet' => 'Revenu', 'date' => today()->subDays(20), 'envoye_le' => today()->subDays(20), 'accuse_le' => today()->subDays(2)]);
        Courrier::create(['numero' => 'CS-2026-0004', 'objet' => 'Sans accusé', 'date' => today()->subDays(20), 'envoye_le' => today()->subDays(20), 'accuse_requis' => false] + $base);

        // Seul le courrier parti depuis plus de 15 jours, accusé toujours attendu, est à relancer
        $this->assertSame([$ancien->id], Courrier::accusesARelancer($secretaire)->pluck('id')->all());
        $this->assertSame(16, $ancien->fresh()->joursDepuisEnvoi());
        $cloche = collect(Notifications::pour($secretaire))->where('groupe', 'Courrier')->values();
        $this->assertCount(1, $cloche);
        $this->assertSame('Accusé de réception non revenu : CS-2026-0001', $cloche[0]['titre']);
        $this->assertStringContainsString('il y a 16 jours', $cloche[0]['sous']);

        // En lecture seule, on n'est rappelé que pour ses propres courriers ou ceux qui nous sont confiés
        $this->assertCount(0, Courrier::accusesARelancer($commercial)->get());
        $ancien->update(['affecte_a' => $commercial->id]);
        $this->assertSame([$ancien->id], Courrier::accusesARelancer($commercial)->pluck('id')->all());

        // Le récapitulatif du matin le mentionne
        $this->artisan('erp:rappels', ['--apercu' => true])->assertSuccessful();
    }
}
