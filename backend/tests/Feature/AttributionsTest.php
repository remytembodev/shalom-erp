<?php

namespace Tests\Feature;

use App\Mail\MessageErp;
use App\Models\Avis;
use App\Models\Compte;
use App\Models\Demande;
use App\Models\Devis;
use App\Models\Opportunite;
use App\Models\Projet;
use App\Models\Tache;
use App\Models\Tiers;
use App\Models\User;
use App\Support\Push;
use App\Support\Vente;
use Database\Seeders\ReferenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Chacun est prévenu (historique « Pour vous », e-mail, téléphone) quand quelque chose lui est confié ou le concerne. */
class AttributionsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        ReferenceSeeder::semer();
        Mail::fake();
        Http::fake([Push::EXPO_URL => Http::response(['data' => [['status' => 'ok', 'id' => 'x']]])]);
    }

    private function user(string $role, string $nom): User
    {
        $u = User::create(['name' => $nom, 'email' => strtolower($nom).'@test.cd', 'password' => 'motdepasse1', 'role' => $role]);
        $u->forceFill(['deux_facteurs_secret' => encrypt('JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP'), 'deux_facteurs_actif_le' => now(), 'confidentialite_acceptee_le' => now()])->save();

        return $u;
    }

    private function courriel(string $email, string $sujet): void
    {
        Mail::assertSent(MessageErp::class, fn (MessageErp $m) => $m->hasTo($email) && str_contains($m->sujet, $sujet));
    }

    private function aucunCourriel(string $email): void
    {
        Mail::assertNotSent(MessageErp::class, fn (MessageErp $m) => $m->hasTo($email));
    }

    public function test_tache_confiee_depuis_le_site_et_l_application(): void
    {
        $chef = $this->user('chef_projet', 'Chef');
        $tech = $this->user('technicien', 'Tech');
        $p = Projet::create(['nom' => 'Wifi hôtel', 'chef_id' => $chef->id, 'statut' => 'En cours']);

        // Site : le chef confie une tâche au technicien → e-mail + avis « Pour vous » ; un seul envoi
        $this->actingAs($chef)->post("/projets/{$p->id}/taches", ['titre' => 'Tirage câbles', 'responsable_id' => $tech->id, 'priorite' => 'Normale'])->assertRedirect();
        $t = Tache::firstOrFail();
        $this->courriel('tech@test.cd', 'Tâche confiée : Tirage câbles');
        Mail::assertSent(MessageErp::class, 1);
        $avis = Avis::where('user_id', $tech->id)->sole();
        $this->assertSame("/taches/{$t->id}", $avis->lien);
        $this->assertSame($chef->id, $avis->auteur_id);

        // Le chef qui se confie une tâche à lui-même n'est pas prévenu
        $this->post("/projets/{$p->id}/taches", ['titre' => 'Réception', 'responsable_id' => $chef->id, 'priorite' => 'Normale']);
        $this->aucunCourriel('chef@test.cd');

        // Le technicien termine la tâche : le chef de projet l'apprend
        $this->actingAs($tech)->post("/taches/{$t->id}", ['statut' => 'Terminé']);
        $this->courriel('chef@test.cd', 'Tâche terminée : Tirage câbles');

        // Application : même règle (jeton du chef)
        $tech2 = $this->user('technicien', 'Paul');
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($chef);
        $this->postJson("/api/projets/{$p->id}/taches", ['titre' => 'Baies', 'responsable_id' => $tech2->id, 'priorite' => 'Haute'])->assertSuccessful();
        $this->courriel('paul@test.cd', 'Tâche confiée : Baies');
    }

    public function test_avis_dans_la_cloche_du_site_et_de_l_application(): void
    {
        $dir = $this->user('direction', 'Remy');
        $com = $this->user('commercial', 'Marie');
        $this->actingAs($dir);
        $t = Tiers::create(['type' => 'prospect', 'nom' => 'Clinique', 'commercial_id' => $com->id]);
        $this->courriel('marie@test.cd', 'Prospect confié : Clinique');

        // Site : sous la cloche, rubrique « Pour vous » ; un clic ouvre la fiche et marque l'avis lu
        $avis = Avis::where('user_id', $com->id)->sole();
        $this->actingAs($com)->get('/prospects')->assertOk()->assertSee('Pour vous')->assertSee('Prospect confié : Clinique')->assertSee("/avis/{$avis->id}");
        $this->actingAs($dir)->get("/avis/{$avis->id}")->assertNotFound(); // l'avis d'un autre
        $this->actingAs($com)->get("/avis/{$avis->id}")->assertRedirect("/prospects/{$t->id}");
        $this->assertNotNull($avis->fresh()->lu_le);
        $this->get('/prospects')->assertDontSee('Prospect confié : Clinique');

        // Application : l'avis mène à l'écran de la fiche ; « lu » et « tout lu »
        $t->update(['commercial_id' => $dir->id]);
        $this->actingAs($dir); // la direction réattribue à Marie
        $t->update(['commercial_id' => $com->id]);
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($com);
        $n = collect($this->getJson('/api/notifications')->assertOk()->json())->firstWhere('groupe', 'Pour vous');
        $this->assertSame(['nom' => 'prospect', 'id' => $t->id], $n['cible']);
        $this->postJson("/api/avis/{$n['avis']}/lu")->assertOk();
        $this->assertNull(collect($this->getJson('/api/notifications')->json())->firstWhere('groupe', 'Pour vous'));
        $this->actingAs($dir);
        $t->update(['commercial_id' => $dir->id]);
        $t->update(['commercial_id' => $com->id]);
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($com);
        $this->postJson('/api/avis/tout-lu')->assertOk();
        $this->assertSame(0, Avis::where('user_id', $com->id)->whereNull('lu_le')->count());
    }

    public function test_projet_affaire_devis_depense_et_paiement(): void
    {
        $dir = $this->user('direction', 'Remy');
        $chef = $this->user('chef_projet', 'Chef');
        $com = $this->user('commercial', 'Marie');
        $fin = $this->user('financier', 'Caisse');
        $this->actingAs($dir);

        $client = Tiers::create(['type' => 'client', 'nom' => 'Hôtel Fleuve', 'commercial_id' => $com->id]);
        $p = Projet::create(['nom' => 'Caméras hôtel', 'tiers_id' => $client->id, 'chef_id' => $chef->id, 'statut' => 'En cours']);
        $this->courriel('chef@test.cd', 'Projet confié : Caméras hôtel');

        // Affaire gagnée : la direction (sauf l'auteur) et le commercial sont prévenus
        $o = Opportunite::create(['tiers_id' => $client->id, 'titre' => 'Vidéosurveillance', 'montant' => 5000, 'commercial_id' => $com->id]);
        $this->courriel('marie@test.cd', 'Affaire confiée : Vidéosurveillance');
        $dir2 = $this->user('direction', 'Josue');
        $o->update(['etape' => 'Gagné']);
        $this->courriel('marie@test.cd', 'Affaire gagnée');
        $this->courriel('josue@test.cd', 'Affaire gagnée');

        // Devis accepté : le commercial de l'affaire
        $d = Devis::create(['numero' => 'DV-1', 'tiers_id' => $client->id, 'opportunite_id' => $o->id, 'date' => today(), 'devise' => 'USD', 'total' => 5000, 'statut' => 'Envoyé']);
        $d->update(['statut' => 'Accepté']);
        $this->courriel('marie@test.cd', 'Devis DV-1 accepté');

        // Dépense payée : le demandeur
        $dem = Demande::create(['demandeur_id' => $chef->id, 'montant' => 80, 'devise' => 'USD', 'motif' => 'Câbles', 'statut' => 'Approuvée', 'date' => today()]);
        $this->actingAs($fin);
        $dem->update(['statut' => 'Payée']);
        $this->courriel('chef@test.cd', 'Votre dépense est payée');

        // Paiement d'une facture : commercial du client et chef du projet
        $caisse = Compte::create(['nom' => 'Caisse', 'type' => 'caisse', 'devise' => 'USD', 'solde_initial' => 0]);
        $f = Vente::facturer(['tiers_id' => $client->id, 'projet_id' => $p->id, 'devise' => 'USD', 'date' => today()->toDateString(), 'echeance' => today()->addDays(10)->toDateString()],
            [['designation' => 'Acompte', 'quantite' => 1, 'prix' => 300]]);
        $this->post("/factures/{$f->id}/paiements", ['compte_id' => $caisse->id, 'montant' => '100', 'date' => today()->toDateString()]);
        $this->courriel('marie@test.cd', "Paiement reçu : facture {$f->numero}");
        $this->courriel('chef@test.cd', "Paiement reçu : facture {$f->numero}");
    }

    public function test_preferences_et_actions_automatiques(): void
    {
        $dir = $this->user('direction', 'Remy');
        $chef = $this->user('chef_projet', 'Chef');

        // Sans action d'une personne (import, tâche planifiée) : personne n'est prévenu
        Projet::create(['nom' => 'Import', 'chef_id' => $chef->id, 'statut' => 'En cours']);
        Mail::assertNothingSent();
        $this->assertSame(0, Avis::count());

        // E-mails coupés dans ses préférences : pas d'e-mail, mais l'avis reste dans l'application
        $chef->update(['notifications_email' => false]);
        $this->actingAs($dir);
        Projet::create(['nom' => 'Data center', 'chef_id' => $chef->id, 'statut' => 'En cours']);
        $this->aucunCourriel('chef@test.cd');
        $this->assertSame(1, Avis::where('user_id', $chef->id)->count());

        // Un compte désactivé ne reçoit rien
        $chef->update(['actif' => false]);
        Projet::create(['nom' => 'Fibre', 'chef_id' => $chef->id, 'statut' => 'En cours']);
        $this->assertSame(1, Avis::where('user_id', $chef->id)->count());
    }
}
