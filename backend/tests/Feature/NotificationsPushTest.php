<?php

namespace Tests\Feature;

use App\Mail\MessageErp;
use App\Models\AppareilPush;
use App\Models\User;
use App\Support\Notifier;
use App\Support\Push;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Notifications push : abonnement du navigateur et du téléphone, envoi, confidentialité, nettoyage. */
class NotificationsPushTest extends TestCase
{
    use RefreshDatabase;

    private const ADRESSE = 'https://fcm.googleapis.com/fcm/send/abc123';

    private const CLES = ['p256dh' => 'BNcRdreALRFXTkOOUHK1EtK2wtaz5Ry4YfYCA_0QTpQtUbVlUls0VJXg7A8u-Ts1XbjhazAkj7I99e8QcYP7DkM', 'auth' => 'tBHItJI5svbpez7KI4CCXg'];

    private array $envoisWeb = [];

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Push::$simulerWeb = function ($appareils, string $contenu) {
            $this->envoisWeb[] = ['nb' => $appareils->count(), 'contenu' => json_decode($contenu, true)];

            return [];
        };
    }

    protected function tearDown(): void
    {
        Push::$simulerWeb = null;
        parent::tearDown();
    }

    private function compte(string $role = 'technicien', string $n = ''): User
    {
        return User::create(['name' => "Compte $n", 'email' => "$role$n@test.cd", 'password' => 'motdepasse1', 'role' => $role]);
    }

    public function test_un_navigateur_s_abonne_et_recoit_le_detail_chiffre(): void
    {
        $u = $this->compte();
        $this->actingAs($u)->get('/securite')->assertOk()->assertSee('push-navigateur', false)->assertSee(Push::clePublique());
        $this->postJson('/notifications/push/abonner', ['endpoint' => self::ADRESSE, 'keys' => self::CLES])->assertOk();
        $this->assertSame(1, AppareilPush::where('user_id', $u->id)->where('type', 'web')->count());

        Notifier::utilisateur($u, new MessageErp('Nouvelle tâche : Tirage câbles', 'Chef vous a confié la tâche.', [], Notifier::url('/taches/7')));
        $this->assertSame('Nouvelle tâche : Tirage câbles', $this->envoisWeb[0]['contenu']['titre']);
        $this->assertSame('/taches/7', $this->envoisWeb[0]['contenu']['lien']);
    }

    public function test_seuls_les_services_de_push_connus_sont_acceptes(): void
    {
        // Un abonnement forgé ne doit pas faire appeler n'importe quelle adresse par le serveur
        $this->actingAs($this->compte());
        foreach (['https://exemple-pirate.cd/collecte', 'http://fcm.googleapis.com/fcm/send/x', 'https://127.0.0.1/x', 'https://fcm.googleapis.com.pirate.cd/x'] as $adresse) {
            $this->postJson('/notifications/push/abonner', ['endpoint' => $adresse, 'keys' => self::CLES])->assertStatus(422);
        }
        $this->postJson('/notifications/push/abonner', ['endpoint' => 'https://updates.push.services.mozilla.com/wpush/v2/x', 'keys' => self::CLES])->assertOk();
        $this->assertSame(1, AppareilPush::count());
    }

    public function test_le_telephone_ne_recoit_que_la_categorie(): void
    {
        Http::fake([Push::EXPO_URL => Http::response(['data' => [['status' => 'ok', 'id' => 'x']]])]);
        $u = $this->compte();
        Sanctum::actingAs($u);
        $this->postJson('/api/notifications/appareil', ['jeton' => 'https://pirate.cd'])->assertStatus(422);
        $this->postJson('/api/notifications/appareil', ['jeton' => 'ExponentPushToken[abcDEF123]', 'appareil' => 'Mobile android'])->assertOk();

        Notifier::utilisateur($u, new MessageErp('Nouvelle tâche : Tirage câbles chez Hôtel Bel Horizon', 'Détail confidentiel', [], Notifier::url('/taches/7')));
        Http::assertSent(function ($requete) {
            $m = $requete->data()[0];

            return $m['to'] === 'ExponentPushToken[abcDEF123]' && $m['title'] === 'Ekenge Pilote'
                && str_starts_with($m['body'], 'Nouvelle tâche') && ! str_contains(json_encode($m, JSON_UNESCAPED_UNICODE), 'Hôtel')
                && $m['data']['cible'] === ['nom' => 'tache', 'id' => 7];
        });
    }

    public function test_appareils_desinstalles_oublies_et_preferences_respectees(): void
    {
        $u = $this->compte();
        AppareilPush::enregistrer($u, 'expo', 'ExponentPushToken[ancien]');
        Http::fake([Push::EXPO_URL => Http::response(['data' => [['status' => 'error', 'message' => 'not registered', 'details' => ['error' => 'DeviceNotRegistered']]]])]);
        $this->assertSame(0, Push::envoyer($u, 'Essai', 'x'));
        $this->assertSame(0, AppareilPush::count()); // téléphone désinstallé : oublié

        // Préférence décochée, compte désactivé : rien n'est envoyé
        AppareilPush::enregistrer($u, 'expo', 'ExponentPushToken[nouveau]');
        $u->update(['notifications_push' => false]);
        $this->assertSame(0, Push::envoyer($u->fresh(), 'Essai', 'x'));
        $u->update(['notifications_push' => true, 'actif' => false]);
        $this->assertSame(0, Push::envoyer($u->fresh(), 'Essai', 'x'));
    }

    public function test_a_la_deconnexion_le_navigateur_et_le_telephone_sont_retires(): void
    {
        $u = $this->compte();
        $this->actingAs($u)->postJson('/notifications/push/abonner', ['endpoint' => self::ADRESSE, 'keys' => self::CLES])->assertOk();
        $this->post('/deconnexion')->assertRedirect('/connexion');
        $this->assertSame(0, AppareilPush::where('type', 'web')->count());

        Sanctum::actingAs($u);
        $this->postJson('/api/notifications/appareil', ['jeton' => 'ExponentPushToken[tel]'])->assertOk();
        $this->postJson('/api/notifications/appareil/retirer', ['jeton' => 'ExponentPushToken[tel]'])->assertOk();
        $this->assertSame(0, AppareilPush::count());

        // Un même téléphone passé à un autre compte change de propriétaire (pas de fuite vers l'ancien)
        AppareilPush::enregistrer($u, 'expo', 'ExponentPushToken[partage]');
        $autre = $this->compte('technicien', '2');
        AppareilPush::enregistrer($autre, 'expo', 'ExponentPushToken[partage]');
        $this->assertSame([$autre->id], AppareilPush::pluck('user_id')->all());
    }

    public function test_la_notification_d_essai_verifie_la_remise_par_google(): void
    {
        $u = $this->compte();
        AppareilPush::enregistrer($u, 'expo', 'ExponentPushToken[telephone]');
        Sanctum::actingAs($u);

        $recu = ['status' => 'ok'];
        Http::fake(function ($requete) use (&$recu) {
            return $requete->url() === Push::EXPO_RECUS_URL
                ? Http::response(['data' => ['ticket-1' => $recu]])
                : Http::response(['data' => [['status' => 'ok', 'id' => 'ticket-1']]]);
        });

        // Remise confirmée par Google : la notification est dans la barre du téléphone
        $this->postJson('/api/notifications/essai')->assertOk()->assertJsonPath('appareils', 1)->assertJsonPath('probleme', null);
        Http::assertSent(fn ($r) => $r->url() === Push::EXPO_RECUS_URL && $r['ids'] === ['ticket-1']);

        // Clé Firebase absente sur Expo : Expo accepte, Google refuse ; l'application l'explique en clair
        $recu = ['status' => 'error', 'message' => 'Unable to retrieve the FCM server key', 'details' => ['error' => 'InvalidCredentials']];
        $r = $this->postJson('/api/notifications/essai')->assertOk()->assertJsonPath('appareils', 0);
        $this->assertStringContainsString('compte de service Firebase', $r->json('probleme'));
    }
}
