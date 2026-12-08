<?php

namespace Tests\Feature;

use App\Models\ActionProspection;
use App\Models\AppareilPush;
use App\Models\Interaction;
use App\Models\Tiers;
use App\Models\User;
use App\Support\Prospection;
use App\Support\Push;
use Database\Seeders\ReferenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Programme de prospection : droits, répétitions, compte rendu, rappel du jour et du lendemain. */
class ProspectionTest extends TestCase
{
    use RefreshDatabase;

    private function compte(string $role, string $nom): User
    {
        $u = User::create(['name' => $nom, 'email' => strtolower($nom).'@test.cd', 'password' => 'motdepasse1', 'role' => $role]);
        $u->forceFill(['deux_facteurs_secret' => encrypt('JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP'), 'deux_facteurs_actif_le' => now()])->save();

        return $u;
    }

    protected function setUp(): void
    {
        parent::setUp();
        ReferenceSeeder::semer();
        Carbon::setTestNow('2026-12-08 09:00:00'); // un mardi
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_le_commercial_construit_son_programme_avec_repetitions(): void
    {
        $c = $this->compte('commercial', 'Paul');
        $t = Tiers::create(['type' => 'prospect', 'nom' => 'Hôtel Fleuve', 'commercial_id' => $c->id]);
        $this->actingAs($c);

        $this->post('/prospection/actions', ['commercial' => $c->id, 'date' => '2026-12-08', 'heure' => '09:30', 'type' => 'Démarchage terrain',
            'cible' => 'Boulevard du 30 juin', 'objectif' => 'Déposer des plaquettes', 'repeter' => 'semaine'])
            ->assertRedirect('/prospection?commercial='.$c->id.'&mois=2026-12#j-2026-12-08');
        // Mardi à vendredi de la même semaine
        $this->assertSame(['2026-12-08', '2026-12-09', '2026-12-10', '2026-12-11'],
            ActionProspection::orderBy('date')->get()->map(fn ($a) => $a->date->toDateString())->all());

        $this->post('/prospection/actions', ['commercial' => $c->id, 'date' => '2026-12-14', 'type' => 'Visite', 'tiers_id' => $t->id, 'repeter' => 'mois']);
        $this->assertSame(3, ActionProspection::where('tiers_id', $t->id)->count()); // 14, 21 et 28 décembre

        // Ni prospect ni cible : refusé ; date passée : refusée
        $this->post('/prospection/actions', ['commercial' => $c->id, 'date' => '2026-12-09', 'type' => 'Appel'])->assertSessionHasErrors('cible');
        $this->post('/prospection/actions', ['commercial' => $c->id, 'date' => '2026-12-01', 'type' => 'Appel', 'cible' => 'X'])->assertSessionHasErrors('date');

        $this->get('/prospection')->assertOk()->assertSee('Semaine 2')->assertSee('Hôtel Fleuve')->assertSee('Boulevard du 30 juin');
        $this->get('/prospection?mois=2027-01')->assertOk()->assertSee('janvier 2027');
    }

    public function test_un_commercial_ne_touche_pas_au_programme_d_un_autre_mais_la_direction_oui(): void
    {
        $a = $this->compte('commercial', 'Paul');
        $b = $this->compte('commercial', 'Marie');
        $d = $this->compte('direction', 'Directeur');

        $this->actingAs($a)->get('/prospection?commercial='.$b->id)->assertForbidden();
        $this->actingAs($a)->post('/prospection/actions', ['commercial' => $b->id, 'date' => '2026-12-09', 'type' => 'Appel', 'cible' => 'X'])->assertForbidden();

        $this->actingAs($d)->post('/prospection/actions', ['commercial' => $b->id, 'date' => '2026-12-09', 'type' => 'Appel', 'cible' => 'Banque du centre']);
        $x = ActionProspection::firstOrFail();
        $this->assertSame([$b->id, $d->id], [$x->user_id, $x->auteur_id]);
        $this->actingAs($d)->get('/prospection?commercial='.$b->id)->assertOk()->assertSee('Programme de Marie')->assertSee('Banque du centre');
        $this->actingAs($a)->post('/prospection/actions/'.$x->id.'/annuler')->assertForbidden();

        $this->actingAs($d)->post('/prospection/objectifs', ['commercial' => $b->id, 'mois' => '2026-12', 'objectif_visites' => 20, 'orientations' => 'Gombe et Limete'])->assertSessionHasNoErrors();
        $this->actingAs($b)->get('/prospection')->assertSee('Gombe et Limete');
        $this->assertSame(20, Prospection::bilan($b->id, today())['visites']['objectif']);
    }

    public function test_une_action_faite_note_l_echange_sur_la_fiche_et_se_reporte(): void
    {
        $c = $this->compte('commercial', 'Paul');
        $t = Tiers::create(['type' => 'prospect', 'nom' => 'Clinique Ngaliema', 'commercial_id' => $c->id]);
        $this->actingAs($c);
        $auj = ActionProspection::create(['user_id' => $c->id, 'date' => '2026-12-08', 'type' => 'Rendez-vous', 'tiers_id' => $t->id, 'statut' => 'Prévue']);
        $demain = ActionProspection::create(['user_id' => $c->id, 'date' => '2026-12-09', 'type' => 'Appel', 'cible' => 'Pharmacie', 'statut' => 'Prévue']);

        $this->post('/prospection/actions/'.$auj->id.'/faite', ['compte_rendu' => ''])->assertSessionHasErrors('compte_rendu');
        $this->post('/prospection/actions/'.$demain->id.'/faite', ['compte_rendu' => 'Fait'])->assertSessionHasErrors('date');
        $this->post('/prospection/actions/'.$auj->id.'/faite', ['compte_rendu' => 'Intéressés par 6 caméras'])->assertSessionHasNoErrors();
        $this->assertSame('Faite', $auj->fresh()->statut);
        $echange = Interaction::where('tiers_id', $t->id)->firstOrFail();
        $this->assertSame(['Réunion', 'Intéressés par 6 caméras'], [$echange->type, $echange->compte_rendu]);

        // Report : la date change et le report est compté
        $this->post('/prospection/actions/'.$demain->id, ['date' => '2026-12-15', 'type' => 'Appel', 'cible' => 'Pharmacie', 'heure' => '10:00'])->assertSessionHasNoErrors();
        $this->assertSame(['2026-12-15', 1, '10:00'], [$demain->fresh()->date->toDateString(), $demain->fresh()->reports, $demain->fresh()->heure]);
    }

    public function test_le_rappel_annonce_le_programme_du_jour_et_du_lendemain(): void
    {
        $c = $this->compte('commercial', 'Paul');
        $this->assertNull(Prospection::rappel($c));
        ActionProspection::create(['user_id' => $c->id, 'date' => '2026-12-08', 'heure' => '09:00', 'type' => 'Visite', 'cible' => 'Hôtel A', 'objectif' => 'Rencontrer le gérant', 'statut' => 'Prévue']);
        ActionProspection::create(['user_id' => $c->id, 'date' => '2026-12-09', 'type' => 'Appel', 'cible' => 'Banque B', 'statut' => 'Prévue']);
        ActionProspection::create(['user_id' => $c->id, 'date' => '2026-12-09', 'type' => 'Appel', 'cible' => 'Banque C', 'statut' => 'Prévue']);
        ActionProspection::create(['user_id' => $c->id, 'date' => '2026-12-04', 'type' => 'Appel', 'cible' => 'Oubli', 'statut' => 'Prévue']);

        $r = Prospection::rappel($c);
        $this->assertSame("Programme de prospection : 1 action aujourd'hui, 2 actions demain", $r['titre']);
        $this->assertSame(['09:00 · Visite · Hôtel A — Rencontrer le gérant'], $r['aujourdhui']);
        $this->assertSame(1, $r['retard']);

        // Notification du matin : sur le téléphone, seulement les nombres, et elle ouvre le programme
        Http::fake([Push::EXPO_URL => Http::response(['data' => [['status' => 'ok', 'id' => 'x']]])]);
        AppareilPush::create(['user_id' => $c->id, 'type' => 'expo', 'jeton' => 'ExponentPushToken[abc]', 'empreinte' => hash('sha256', 'ExponentPushToken[abc]')]);
        $this->artisan('erp:prospection')->assertSuccessful();
        Http::assertSent(function ($requete) {
            $m = $requete->data()[0];

            return str_starts_with($m['body'], "Prospection : 1 action aujourd'hui, 2 actions demain, 1 en retard")
                && ! str_contains($m['body'], 'Hôtel') && $m['data']['cible'] === ['nom' => 'prospection'];
        });
    }

    public function test_l_application_mobile_affiche_la_semaine_et_note_les_gestes_du_terrain(): void
    {
        $c = $this->compte('commercial', 'Paul');
        $autre = $this->compte('commercial', 'Marie');
        Sanctum::actingAs($c);
        $this->postJson('/api/prospection/actions', ['date' => '2026-12-08', 'heure' => '10:00', 'type' => 'Visite', 'cible' => 'Hôtel Fleuve'])->assertCreated()->assertJsonPath('ajoutees', 1);
        $this->postJson('/api/prospection/actions', ['date' => '2026-12-10', 'type' => 'Appel', 'cible' => 'Banque', 'repeter' => 'mois'])->assertJsonPath('ajoutees', 4);
        $this->postJson('/api/prospection/actions', ['commercial' => $autre->id, 'date' => '2026-12-10', 'type' => 'Appel', 'cible' => 'X'])->assertForbidden();

        $s = $this->getJson('/api/prospection')->assertOk()->assertJsonPath('debut', '2026-12-07')->assertJsonPath('titre', 'Du 7 au 13 décembre')
            ->assertJsonPath('jours.1.aujourdhui', true)->assertJsonPath('jours.1.actions.0.cible', 'Hôtel Fleuve')->assertJsonPath('modifiable', true);
        $id = $s->json('jours.1.actions.0.id');
        $this->getJson('/api/prospection?semaine=2026-12-28')->assertJsonPath('titre', 'Du 28 décembre au 3 janvier')->assertJsonPath('jours.3.actions.0.type', 'Appel');
        $this->getJson('/api/prospection?commercial='.$autre->id)->assertForbidden();

        $this->postJson("/api/prospection/actions/$id/faite", ['compte_rendu' => ''])->assertStatus(422);
        $this->postJson("/api/prospection/actions/$id/faite", ['compte_rendu' => 'Gérant absent, rappeler lundi'])->assertJsonPath('statut', 'Faite');
        $appel = ActionProspection::where('cible', 'Banque')->orderBy('date')->first();
        $this->postJson("/api/prospection/actions/{$appel->id}/reporter", ['date' => '2026-12-11', 'heure' => '15:00'])->assertJsonPath('date', '2026-12-11')->assertJsonPath('reports', 1);
        $this->postJson("/api/prospection/actions/{$appel->id}/annuler")->assertJsonPath('statut', 'Annulée');
        $this->getJson('/api/prospection')->assertJsonPath('bilan.actions.faites', 1);
    }

    public function test_une_relance_du_jour_arrive_dans_la_barre_de_notifications_le_matin_et_l_apres_midi(): void
    {
        $c = $this->compte('commercial', 'Paul');
        $c->forceFill(['notifications_email' => false])->save(); // notifications sur le téléphone seulement
        $t = Tiers::create(['type' => 'prospect', 'nom' => 'Hôtel Fleuve', 'commercial_id' => $c->id]);
        $r = $t->relances()->create(['libelle' => 'Rappeler pour le devis', 'echeance' => today(), 'user_id' => $c->id]);
        AppareilPush::create(['user_id' => $c->id, 'type' => 'expo', 'jeton' => 'ExponentPushToken[abc]', 'empreinte' => hash('sha256', 'ExponentPushToken[abc]')]);
        Http::fake([Push::EXPO_URL => Http::response(['data' => [['status' => 'ok', 'id' => 'x']]])]);

        // 7 h : le récapitulatif annonce la relance, sans le nom du client
        $this->artisan('erp:rappels')->assertSuccessful();
        Http::assertSent(fn ($q) => str_starts_with($q->data()[0]['body'], "Aujourd'hui : 1 relance à faire") && ! str_contains($q->data()[0]['body'], 'Fleuve'));

        // 14 h : toujours pas faite, nouveau rappel
        Http::fake([Push::EXPO_URL => Http::response(['data' => [['status' => 'ok', 'id' => 'x']]])]);
        $this->artisan('erp:rappel-apres-midi')->assertSuccessful();
        Http::assertSent(fn ($q) => str_starts_with($q->data()[0]['body'], "Pas encore fait aujourd'hui : 1 relance"));

        // Faite : plus de rappel l'après-midi
        $r->update(['fait' => true]);
        Http::fake([Push::EXPO_URL => Http::response(['data' => [['status' => 'ok', 'id' => 'x']]])]);
        $this->artisan('erp:rappel-apres-midi')->assertSuccessful();
        Http::assertNothingSent();

        // Le bouton d'essai de l'application
        Http::fake([Push::EXPO_URL => Http::response(['data' => [['status' => 'ok', 'id' => 'x']]])]);
        Sanctum::actingAs($c);
        $this->postJson('/api/notifications/essai')->assertOk()->assertJsonPath('appareils', 1);
    }
}
