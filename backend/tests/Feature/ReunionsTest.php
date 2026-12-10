<?php

namespace Tests\Feature;

use App\Models\Avis;
use App\Models\Reunion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request as RequeteHttp;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Salle de réunion en ligne : planification, invitations, accès, laissez-passer LiveKit, fin et modération. */
class ReunionsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.livekit' => ['url' => 'wss://salle.test', 'key' => 'cle-essai', 'secret' => 'secret-essai-suffisamment-long-pour-hs256']]);
        Http::fake(['salle.test/*' => Http::response([], 200)]);
    }

    private function compte(string $role, string $n = ''): User
    {
        $u = User::create(['name' => "Compte $role$n", 'email' => "$role$n@test.cd", 'password' => 'motdepasse1', 'role' => $role]);
        $u->forceFill(['deux_facteurs_secret' => encrypt('JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP'), 'deux_facteurs_actif_le' => now()])->save();

        return $u;
    }

    /** Décode un jeton JWT en vérifiant sa signature HS256. */
    private function decoder(string $jwt): array
    {
        [$e, $c, $s] = explode('.', $jwt);
        $attendue = rtrim(strtr(base64_encode(hash_hmac('sha256', "$e.$c", 'secret-essai-suffisamment-long-pour-hs256', true)), '+/', '-_'), '=');
        $this->assertSame($attendue, $s, 'Signature du laissez-passer invalide');

        return json_decode(base64_decode(strtr($c, '-_', '+/')), true);
    }

    private function planifier(User $org, array $invites, string $quand = '+1 day 10:00'): Reunion
    {
        $debut = now()->modify($quand);
        $this->actingAs($org)->post('/reunions', ['titre' => 'Point hebdomadaire', 'date' => $debut->format('Y-m-d'), 'heure' => $debut->format('H:i'),
            'duree' => 60, 'invites' => array_map(fn ($u) => $u->id, $invites)])->assertRedirect();

        return Reunion::latest('id')->firstOrFail();
    }

    public function test_planifier_previent_les_invites_et_reste_privee(): void
    {
        $org = $this->compte('commercial');
        $dir = $this->compte('direction');
        $autre = $this->compte('technicien');
        $r = $this->planifier($org, [$dir]);

        $this->assertSame([$dir->id], $r->invites->pluck('id')->all());
        $this->assertSame('À venir', $r->statut());
        $this->assertTrue(Avis::where('user_id', $dir->id)->where('titre', 'Réunion : Point hebdomadaire')->exists());
        $this->assertFalse(Avis::where('user_id', $org->id)->exists());
        $this->assertMatchesRegularExpression('/^reunion-[a-z0-9]{24}$/', $r->salle);

        $this->actingAs($dir)->get('/reunions')->assertOk()->assertSee('Point hebdomadaire');
        $this->actingAs($dir)->get('/reunions/'.$r->id)->assertOk()->assertSee('Compte commercial');
        // Une personne non invitée ne voit rien
        $this->actingAs($autre)->get('/reunions/'.$r->id)->assertNotFound();
        $this->actingAs($autre)->postJson('/reunions/'.$r->id.'/jeton')->assertNotFound();
        $this->actingAs($autre)->get('/reunions')->assertOk()->assertDontSee('Point hebdomadaire');
    }

    public function test_la_salle_n_ouvre_que_15_minutes_avant(): void
    {
        $org = $this->compte('commercial');
        $dir = $this->compte('direction');
        $r = $this->planifier($org, [$dir], '+2 hours');

        Sanctum::actingAs($dir);
        $this->postJson('/api/reunions/'.$r->id.'/jeton')->assertStatus(422)->assertJsonFragment(['reunion' => ['La salle ouvrira à '.$r->debut->copy()->subMinutes(15)->format('H:i').', 15 minutes avant le début.']]);
        $this->travelTo($r->debut->copy()->subMinutes(10));
        $this->assertSame('Ouverte', $r->fresh()->statut());
        $this->postJson('/api/reunions/'.$r->id.'/jeton')->assertOk();
        // 12 heures après la fin prévue, une réunion oubliée est terminée
        $this->travelTo($r->fin()->addHours(13));
        $this->assertSame('Terminée', $r->fresh()->statut());
        $this->postJson('/api/reunions/'.$r->id.'/jeton')->assertStatus(422);
    }

    public function test_laissez_passer_signe_sans_camera_et_droits_d_organisateur(): void
    {
        $org = $this->compte('commercial');
        $dir = $this->compte('direction');
        $this->actingAs($org)->post('/reunions', ['maintenant' => 1, 'titre' => 'Urgence chantier', 'duree' => 30, 'invites' => [$dir->id]])
            ->assertRedirect();
        $r = Reunion::latest('id')->firstOrFail();
        $this->assertSame('Ouverte', $r->statut());
        $this->assertTrue(Avis::where('user_id', $dir->id)->where('titre', 'Compte commercial vous attend en réunion')->exists());

        $reponse = $this->actingAs($dir)->postJson('/reunions/'.$r->id.'/jeton')->assertOk()->assertJsonPath('url', 'wss://salle.test')->json();
        $c = $this->decoder($reponse['jeton']);
        $this->assertSame('cle-essai', $c['iss']);
        $this->assertSame('u'.$dir->id, $c['sub']);
        $this->assertSame('Compte direction', $c['name']);
        $this->assertSame($r->salle, $c['video']['room']);
        $this->assertTrue($c['video']['roomJoin']);
        $this->assertSame(['microphone', 'screen_share', 'screen_share_audio'], $c['video']['canPublishSources']);
        $this->assertFalse($c['video']['roomAdmin']);
        $this->assertGreaterThan(time(), $c['exp']);
        $this->assertNotNull($r->fresh()->ouverte_le);
        $this->assertNotNull($r->invites()->first()->pivot->rejoint_le);

        $org = $this->decoder($this->actingAs($org)->postJson('/reunions/'.$r->id.'/jeton')->json('jeton'));
        $this->assertTrue($org['video']['roomAdmin']);
    }

    public function test_sans_configuration_la_salle_l_indique_clairement(): void
    {
        config(['services.livekit.secret' => null]);
        $org = $this->compte('commercial');
        $dir = $this->compte('direction');
        $this->actingAs($org)->post('/reunions', ['maintenant' => 1, 'titre' => 'Essai', 'duree' => 30, 'invites' => [$dir->id]]);
        $r = Reunion::latest('id')->firstOrFail();
        $this->actingAs($dir)->postJson('/reunions/'.$r->id.'/jeton')->assertStatus(422)->assertJsonFragment(['reunion' => ["La salle de réunion n'est pas encore configurée sur le serveur. Prévenez l'administrateur (réglages LiveKit)."]]);
    }

    public function test_seul_l_organisateur_termine_et_la_salle_est_fermee_sur_le_serveur(): void
    {
        $org = $this->compte('commercial');
        $dir = $this->compte('direction');
        $this->actingAs($org)->post('/reunions', ['maintenant' => 1, 'titre' => 'Revue', 'duree' => 30, 'invites' => [$dir->id]]);
        $r = Reunion::latest('id')->firstOrFail();

        $this->actingAs($dir)->postJson('/reunions/'.$r->id.'/terminer')->assertForbidden();
        $this->actingAs($org)->postJson('/reunions/'.$r->id.'/terminer')->assertOk();
        $this->assertSame('Terminée', $r->fresh()->statut());
        Http::assertSent(function (RequeteHttp $q) use ($r) {
            $jeton = $this->decoder(substr($q->header('Authorization')[0], 7));

            return $q->url() === 'https://salle.test/twirp/livekit.RoomService/DeleteRoom' && $q['room'] === $r->salle
                && $jeton['video']['room'] === $r->salle && $jeton['video']['roomAdmin'] === true;
        });
        $this->actingAs($dir)->postJson('/reunions/'.$r->id.'/jeton')->assertStatus(422)->assertJsonFragment(['reunion' => ['Cette réunion est terminée.']]);
        $this->actingAs($dir)->get('/reunions/'.$r->id.'/salle')->assertRedirect('/reunions/'.$r->id);
    }

    public function test_si_le_serveur_de_conference_ne_repond_pas_la_reunion_reste_ouverte(): void
    {
        Http::swap(new Factory);
        Http::fake(['salle.test/*' => Http::response('erreur', 500)]);
        $org = $this->compte('commercial');
        $dir = $this->compte('direction');
        $this->actingAs($org)->post('/reunions', ['maintenant' => 1, 'titre' => 'Revue', 'duree' => 30, 'invites' => [$dir->id]]);
        $r = Reunion::latest('id')->firstOrFail();

        $this->actingAs($org)->postJson('/reunions/'.$r->id.'/terminer')->assertStatus(422)
            ->assertJsonFragment(['reunion' => ["Le serveur de conférence n'a pas répondu : la réunion n'a pas pu être terminée. Réessayez."]]);
        $this->assertSame('Ouverte', $r->fresh()->statut());
        $this->actingAs($dir)->postJson('/reunions/'.$r->id.'/jeton')->assertOk();
    }

    public function test_moderation_couper_un_micro_et_retirer(): void
    {
        $org = $this->compte('commercial');
        $dir = $this->compte('direction');
        $autre = $this->compte('technicien');
        $this->actingAs($org)->post('/reunions', ['maintenant' => 1, 'titre' => 'Revue', 'duree' => 30, 'invites' => [$dir->id]]);
        $r = Reunion::latest('id')->firstOrFail();

        Sanctum::actingAs($org);
        $this->postJson('/api/reunions/'.$r->id.'/moderer', ['action' => 'couper', 'identite' => 'u'.$dir->id, 'piste' => 'TR_abc'])->assertOk();
        Http::assertSent(fn (RequeteHttp $q) => str_ends_with($q->url(), '/MutePublishedTrack') && $q['identity'] === 'u'.$dir->id && $q['track_sid'] === 'TR_abc' && $q['muted'] === true);
        $this->postJson('/api/reunions/'.$r->id.'/moderer', ['action' => 'retirer', 'identite' => 'u'.$dir->id])->assertOk();
        Http::assertSent(fn (RequeteHttp $q) => str_ends_with($q->url(), '/RemoveParticipant') && $q['identity'] === 'u'.$dir->id);
        // Personne étrangère à la réunion : refusé
        $this->postJson('/api/reunions/'.$r->id.'/moderer', ['action' => 'retirer', 'identite' => 'u'.$autre->id])->assertStatus(422);
        // Un invité ne modère pas
        Sanctum::actingAs($dir);
        $this->postJson('/api/reunions/'.$r->id.'/moderer', ['action' => 'retirer', 'identite' => 'u'.$org->id])->assertForbidden();
    }

    public function test_api_mobile_liste_creation_modification_annulation(): void
    {
        $org = $this->compte('commercial');
        $dir = $this->compte('direction');
        $fin = $this->compte('financier');
        Sanctum::actingAs($org);

        $this->postJson('/api/reunions', ['titre' => 'Sans invité', 'date' => now()->addDay()->toDateString(), 'heure' => '09:00', 'duree' => 60, 'invites' => []])
            ->assertStatus(422)->assertJsonValidationErrors('invites');
        $this->postJson('/api/reunions', ['titre' => 'Passé', 'date' => now()->subDay()->toDateString(), 'heure' => '09:00', 'duree' => 60, 'invites' => [$dir->id]])
            ->assertStatus(422)->assertJsonValidationErrors('heure');
        $id = $this->postJson('/api/reunions', ['titre' => 'Comité', 'date' => now()->addDay()->toDateString(), 'heure' => '09:00', 'duree' => 90, 'invites' => [$dir->id]])
            ->assertCreated()->assertJsonPath('statut', 'À venir')->assertJsonPath('gere', true)->json('id');

        $this->getJson('/api/reunions')->assertOk()->assertJsonPath('prochaines.0.titre', 'Comité')->assertJsonFragment(['nom' => 'Compte direction']);

        // Nouvel horaire et nouvelle invitée : chacun est prévenu
        $this->postJson('/api/reunions/'.$id, ['titre' => 'Comité', 'date' => now()->addDays(2)->toDateString(), 'heure' => '11:00', 'duree' => 90, 'invites' => [$dir->id, $fin->id]])
            ->assertOk()->assertJsonPath('heure', '11:00');
        $this->assertTrue(Avis::where('user_id', $dir->id)->where('titre', 'Réunion déplacée : Comité')->exists());
        $this->assertTrue(Avis::where('user_id', $fin->id)->where('titre', 'Réunion : Comité')->exists());

        Sanctum::actingAs($dir);
        $this->postJson('/api/reunions/'.$id.'/annuler')->assertForbidden();
        $this->getJson('/api/reunions/'.$id)->assertOk()->assertJsonPath('gere', false)->assertJsonPath('invites.0.nom', 'Compte direction');
        Sanctum::actingAs($org);
        $this->postJson('/api/reunions/'.$id.'/annuler')->assertOk()->assertJsonPath('statut', 'Annulée');
        $this->assertTrue(Avis::where('user_id', $fin->id)->where('titre', 'Réunion annulée : Comité')->exists());
    }

    public function test_la_salle_charge_des_scripts_presents_dans_le_depot(): void
    {
        $org = $this->compte('commercial');
        $dir = $this->compte('direction');
        $r = $this->planifier($org, [$dir], '+5 minutes');
        $page = $this->actingAs($dir)->get('/reunions/'.$r->id.'/salle')->assertOk()->getContent();
        preg_match_all('#<script src="(/js/[^"?]+)#', $page, $m);
        $this->assertContains('/js/bibliotheques/livekit-client-2.26.3.umd.js', $m[1]);
        foreach ($m[1] as $chemin) {
            $this->assertFileExists(public_path(ltrim($chemin, '/')));
            // Un fichier ignoré par git ne partirait pas en production
            exec('git -C '.escapeshellarg(base_path()).' check-ignore -q '.escapeshellarg('public'.$chemin), $sortie, $code);
            $this->assertNotSame(0, $code, "{$chemin} est ignoré par git");
        }
    }

    public function test_la_cloche_signale_la_reunion_ouverte(): void
    {
        $org = $this->compte('commercial');
        $dir = $this->compte('direction');
        $this->actingAs($org)->post('/reunions', ['maintenant' => 1, 'titre' => 'Brief du matin', 'duree' => 30, 'invites' => [$dir->id]]);
        $r = Reunion::latest('id')->firstOrFail();

        Sanctum::actingAs($dir);
        $this->getJson('/api/notifications')->assertOk()->assertJsonFragment(['titre' => 'Réunion ouverte : Brief du matin', 'cible' => ['nom' => 'reunion', 'id' => $r->id]]);
    }
}
