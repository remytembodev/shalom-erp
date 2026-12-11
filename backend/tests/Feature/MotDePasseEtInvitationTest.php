<?php

namespace Tests\Feature;

use App\Mail\MessageErp;
use App\Models\CleBiometrique;
use App\Models\CompteClient;
use App\Models\Tiers;
use App\Models\User;
use App\Support\Confidentialite;
use App\Support\EspaceClient;
use Database\Seeders\ReferenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Mot de passe changé depuis l'application (personnel) ; invitation d'un client par sa seule adresse e-mail,
 * lien ouvert dans l'application, choix du mot de passe, expiration et nouveau lien.
 */
class MotDePasseEtInvitationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        ReferenceSeeder::semer();
        Mail::fake();
    }

    private function personnel(string $role, string $email): User
    {
        $u = User::create(['name' => ucfirst($role), 'email' => $email, 'password' => 'motdepasse1', 'role' => $role]);
        $u->forceFill(['deux_facteurs_secret' => encrypt('JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP'), 'deux_facteurs_actif_le' => now(),
            'confidentialite_version' => Confidentialite::VERSION, 'confidentialite_acceptee_le' => now()])->save();

        return $u->fresh();
    }

    /** Appel comme depuis le téléphone : aucune session web gardée d'un appel précédent. */
    private function api(): static
    {
        $this->app['auth']->forgetGuards();

        return $this;
    }

    /** Dernier jeton d'invitation envoyé par e-mail à cette adresse. */
    private function jetonEnvoye(string $email): string
    {
        $lien = null;
        Mail::assertSent(MessageErp::class, function (MessageErp $m) use ($email, &$lien) {
            if ($m->hasTo($email) && str_contains((string) $m->lien, '/espace-client/invitation/')) {
                $lien = $m->lien;
            }

            return true;
        });
        $this->assertNotNull($lien, 'Aucun lien envoyé');

        return basename(parse_url($lien, PHP_URL_PATH));
    }

    public function test_le_personnel_change_son_mot_de_passe_dans_l_application(): void
    {
        $u = $this->personnel('technicien', 'tech@test.cd');
        $ce = $u->createToken('Mobile android', ['*'], now()->addDays(30))->plainTextToken;
        $autre = $u->createToken('Autre téléphone', ['*'], now()->addDays(30))->plainTextToken;
        CleBiometrique::create(['user_id' => $u->id, 'empreinte' => hash('sha256', 'cle'), 'appareil' => 'Autre']);
        DB::table('appareils_push')->insert(['user_id' => $u->id, 'type' => 'expo', 'jeton' => 'ExponentPushToken[perdu]', 'empreinte' => hash('sha256', 'perdu'), 'created_at' => now(), 'updated_at' => now()]);
        $h = ['Authorization' => "Bearer $ce"];

        // Mot de passe actuel faux, nouveau trop faible, confirmation différente : refusés
        $this->api()->postJson('/api/mot-de-passe', ['actuel' => 'faux', 'password' => 'nouveau2026a', 'password_confirmation' => 'nouveau2026a'], $h)
            ->assertStatus(422)->assertJsonValidationErrors('actuel');
        $this->api()->postJson('/api/mot-de-passe', ['actuel' => 'motdepasse1', 'password' => 'court', 'password_confirmation' => 'court'], $h)
            ->assertStatus(422)->assertJsonValidationErrors('password');
        $this->api()->postJson('/api/mot-de-passe', ['actuel' => 'motdepasse1', 'password' => 'nouveau2026a', 'password_confirmation' => 'autre2026a'], $h)
            ->assertStatus(422)->assertJsonValidationErrors('password');
        $this->assertTrue(Hash::check('motdepasse1', $u->fresh()->password));

        // Accepté : ce téléphone reste connecté, l'autre appareil et l'empreinte sont révoqués
        $this->api()->postJson('/api/mot-de-passe', ['actuel' => 'motdepasse1', 'password' => 'nouveau2026a', 'password_confirmation' => 'nouveau2026a'], $h)
            ->assertOk()->assertJsonPath('ok', true);
        $this->assertTrue(Hash::check('nouveau2026a', $u->fresh()->password));
        $this->api()->getJson('/api/moi', $h)->assertOk();
        $this->api()->getJson('/api/moi', ['Authorization' => "Bearer $autre"])->assertUnauthorized();
        $this->assertSame(0, CleBiometrique::where('user_id', $u->id)->count());
        // Un téléphone perdu ne reçoit plus les notifications ; le titulaire est prévenu par e-mail
        $this->assertSame(0, DB::table('appareils_push')->where('user_id', $u->id)->count());
        Mail::assertSent(MessageErp::class, fn (MessageErp $m) => $m->hasTo('tech@test.cd') && $m->sujet === 'Mot de passe modifié');
        $this->assertDatabaseHas('journal', ['action' => 'Changement de mot de passe (application mobile)']);

        // Sans jeton : refusé
        $this->api()->postJson('/api/mot-de-passe', [])->assertUnauthorized();
    }

    public function test_invitation_par_adresse_seule_lien_ouvert_dans_l_application(): void
    {
        $dir = $this->personnel('direction', 'dir@test.cd');
        $t = Tiers::create(['type' => 'client', 'nom' => 'Hôtel Fleuve', 'contact' => 'Jean Mukendi', 'commercial_id' => $dir->id]);

        // L'équipe ne saisit que l'adresse : le nom vient de la fiche client
        $this->actingAs($dir, 'web')->post("/prospects/{$t->id}/comptes-clients", ['email' => 'Jean@Hotel.cd'])->assertSessionHasNoErrors();
        $c = CompteClient::where('email', 'jean@hotel.cd')->firstOrFail();
        $this->assertSame('Jean Mukendi', $c->name);
        $this->assertEqualsWithDelta(now()->addHours(EspaceClient::HEURES_INVITATION)->timestamp, $c->jeton_expire->timestamp, 5);
        $jeton = $this->jetonEnvoye('jean@hotel.cd');
        Mail::assertSent(MessageErp::class, fn (MessageErp $m) => $m->hasTo('jean@hotel.cd') && str_contains(json_encode($m->details ?? $m), 'Installez'));
        auth()->guard('web')->logout();

        // La page du lien propose d'ouvrir l'application (formulaire web en secours)
        $this->get("/espace-client/invitation/$jeton")->assertOk()->assertSee('ekengepilote://invitation/'.$jeton, false)->assertSee('Ouvrir dans l\'application', false);
        $this->post("/espace-client/invitation/$jeton", ['password' => 'court', 'password_confirmation' => 'court'])->assertSessionHasErrors('password');

        // L'application lit l'état du lien, puis le client choisit son mot de passe
        $this->api()->getJson("/api/client/invitation/$jeton")->assertOk()
            ->assertJson(['etat' => 'valide', 'email' => 'jean@hotel.cd', 'premiere' => true]);
        $this->api()->postJson("/api/client/invitation/$jeton", ['password' => 'client-2026', 'password_confirmation' => 'client-2026'])
            ->assertStatus(422)->assertJsonValidationErrors('accepte');
        $this->api()->postJson("/api/client/invitation/$jeton", ['password' => 'client-2026', 'password_confirmation' => 'client-2026', 'accepte' => true])
            ->assertOk()->assertJsonPath('email', 'jean@hotel.cd');
        $this->assertSame('Actif', $c->fresh()->etat());
        Mail::assertSent(MessageErp::class, fn (MessageErp $m) => $m->hasTo('jean@hotel.cd') && $m->sujet === 'Mot de passe de votre espace client');

        // Le lien ne sert qu'une fois ; ensuite le client se connecte normalement
        $this->api()->getJson("/api/client/invitation/$jeton")->assertOk()->assertJson(['etat' => 'invalide'])->assertJsonMissing(['email' => 'jean@hotel.cd']);
        $this->api()->postJson("/api/client/invitation/$jeton", ['password' => 'autre-2026', 'password_confirmation' => 'autre-2026', 'accepte' => true])->assertStatus(410);
        $this->api()->postJson('/api/connexion', ['email' => 'jean@hotel.cd', 'password' => 'client-2026'])->assertOk()->assertJsonPath('type', 'client');
    }

    public function test_lien_expire_puis_nouveau_lien(): void
    {
        $dir = $this->personnel('direction', 'dir@test.cd');
        $t = Tiers::create(['type' => 'client', 'nom' => 'Port de Matadi', 'commercial_id' => $dir->id]);
        $c = EspaceClient::inviter($dir, $t, null, 'port@matadi.cd');
        $this->assertSame('Port de Matadi', $c->name);
        $ancien = $this->jetonEnvoye('port@matadi.cd');

        // Passé le délai, le lien ne permet plus de choisir le mot de passe
        $this->travel(EspaceClient::HEURES_INVITATION + 1)->hours();
        $this->api()->getJson("/api/client/invitation/$ancien")->assertOk()->assertJson(['etat' => 'expire'])->assertJsonMissing(['email' => 'port@matadi.cd']);
        $this->api()->postJson("/api/client/invitation/$ancien", ['password' => 'client-2026', 'password_confirmation' => 'client-2026', 'accepte' => true])
            ->assertStatus(410)->assertJsonPath('etat', 'expire');
        $this->get("/espace-client/invitation/$ancien")->assertOk()->assertSee('Lien expiré')->assertSee('nouveau lien');
        $this->assertNull($c->fresh()->active_le);

        // Le client demande un nouveau lien depuis l'application : il part à l'adresse du compte
        Mail::fake();
        $this->api()->postJson("/api/client/invitation/$ancien/renvoyer")->assertOk()->assertJsonPath('ok', true);
        $nouveau = $this->jetonEnvoye('port@matadi.cd');
        $this->assertNotSame($ancien, $nouveau);
        Mail::assertSentCount(1);
        $this->api()->getJson("/api/client/invitation/$nouveau")->assertOk()->assertJson(['etat' => 'valide']);
        // L'ancien lien est désormais inconnu : redemander ne renvoie rien
        Mail::fake();
        $this->api()->postJson("/api/client/invitation/$ancien/renvoyer")->assertOk();
        $this->api()->postJson('/api/client/invitation/'.str_repeat('a', 48).'/renvoyer')->assertOk();
        // Un lien encore valable n'est pas remplacé
        $this->api()->postJson("/api/client/invitation/$nouveau/renvoyer")->assertOk();
        Mail::assertNothingSent();

        // Même chose depuis la page web
        $this->travel(EspaceClient::HEURES_INVITATION + 1)->hours();
        $this->post("/espace-client/invitation/$nouveau/renvoyer")->assertRedirect('/espace-client');
        $this->assertNotSame($nouveau, $this->jetonEnvoye('port@matadi.cd'));

        // Un compte désactivé ne reçoit rien
        $this->travel(EspaceClient::HEURES_INVITATION + 1)->hours();
        $dernier = $this->jetonEnvoye('port@matadi.cd');
        $c->forceFill(['actif' => false])->save();
        Mail::fake();
        $this->api()->postJson("/api/client/invitation/$dernier/renvoyer")->assertOk();
        Mail::assertNothingSent();
    }

    public function test_liens_d_application_configures_par_l_environnement(): void
    {
        $this->get('/.well-known/assetlinks.json')->assertNotFound();
        config(['services.application_mobile.android_sha256' => ['AA:BB'], 'services.application_mobile.apple_team_id' => 'ABCDE12345']);
        $this->get('/.well-known/assetlinks.json')->assertOk()
            ->assertJsonPath('0.target.package_name', 'cd.shalomekenge.erp')->assertJsonPath('0.target.sha256_cert_fingerprints.0', 'AA:BB');
        $this->get('/.well-known/apple-app-site-association')->assertOk()->assertJsonPath('applinks.details.0.appIDs.0', 'ABCDE12345.cd.shalomekenge.erp');
    }
}
