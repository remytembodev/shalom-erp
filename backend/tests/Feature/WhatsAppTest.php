<?php

namespace Tests\Feature;

use App\Mail\MessageErp;
use App\Models\Demande;
use App\Models\Projet;
use App\Models\Relance;
use App\Models\Tiers;
use App\Models\User;
use App\Support\DeuxFacteurs;
use App\Support\WhatsApp;
use Database\Seeders\ReferenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class WhatsAppTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        ReferenceSeeder::semer();
        config(['services.whatsapp.mode' => 'meta', 'services.whatsapp.token' => 'jeton-secret', 'services.whatsapp.numero_id' => '1234567890',
            'services.whatsapp.modele' => 'notification_erp', 'services.whatsapp.langue' => 'fr', 'services.whatsapp.version' => 'v21.0']);
        Http::preventStrayRequests();
    }

    private function user(string $role, array $plus = []): User
    {
        $u = User::create(['name' => ucfirst($role), 'email' => "$role@test.cd", 'password' => 'motdepasse1', 'role' => $role] + $plus);
        if (DeuxFacteurs::obligatoire($u)) {
            $u->forceFill(['deux_facteurs_secret' => encrypt('JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP'), 'deux_facteurs_actif_le' => now()])->save();
        }

        return $u->fresh();
    }

    public function test_numeros_et_nettoyage_du_texte(): void
    {
        $this->assertSame('243810000001', WhatsApp::numero('+243 81 000 0001'));
        $this->assertSame('243810000001', WhatsApp::numero('00243-810-000-001'));
        $this->assertNull(WhatsApp::numero('0810000001')); // numéro local sans indicatif
        $this->assertNull(WhatsApp::numero('12'));
        $this->assertSame('Ligne 1 Ligne 2 fin', WhatsApp::nettoyer("Ligne 1\n\nLigne 2\t     fin", 100));
        $this->assertSame(50, mb_strlen(WhatsApp::nettoyer(str_repeat('a', 200), 50)));
    }

    public function test_demande_de_depense_notifiee_sur_whatsapp_selon_les_preferences(): void
    {
        Mail::fake();
        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.X']]], 200)]);
        $chef = $this->user('chef_projet', ['telephone' => '243810000009', 'notifications_whatsapp' => true]);
        // Direction : WhatsApp seulement. Admin : e-mail seulement.
        $this->user('direction', ['telephone' => '243810000001', 'notifications_whatsapp' => true, 'notifications_email' => false]);
        $this->user('admin', ['telephone' => '243810000002']);
        $projet = Projet::create(['nom' => 'Chantier', 'chef_id' => $chef->id, 'statut' => 'En cours']);

        $this->actingAs($chef)->post('/demandes', ['montant' => 900, 'devise' => 'USD', 'motif' => "Ciment\net sable", 'projet_id' => $projet->id])->assertSessionHasNoErrors();

        Http::assertSentCount(1);
        Http::assertSent(function ($req) {
            $p = $req['template']['components'][0]['parameters'];

            return $req->url() === 'https://graph.facebook.com/v21.0/1234567890/messages' && $req->hasHeader('Authorization', 'Bearer jeton-secret')
                && $req['messaging_product'] === 'whatsapp' && $req['to'] === '243810000001' && $req['type'] === 'template'
                && $req['template']['name'] === 'notification_erp' && $req['template']['language']['code'] === 'fr'
                && $p[0]['text'] === 'Demande de dépense à valider' && str_contains($p[1]['text'], '900,00 USD') && str_contains($p[1]['text'], '/demandes')
                && ! preg_match('/[\n\t]| {5,}/', $p[1]['text']);
        });
        Mail::assertSent(MessageErp::class, fn ($m) => $m->hasTo('admin@test.cd'));
        Mail::assertNotSent(MessageErp::class, fn ($m) => $m->hasTo('direction@test.cd'));

        // La décision revient au demandeur sur WhatsApp et par e-mail
        $this->actingAs(User::where('role', 'direction')->first())->post('/demandes/'.Demande::first()->id.'/decision', ['decision' => 'Approuvée']);
        Http::assertSent(fn ($req) => $req['to'] === '243810000009' && str_contains($req['template']['components'][0]['parameters'][0]['text'], 'approuvée'));
        Mail::assertSent(MessageErp::class, fn ($m) => $m->hasTo('chef_projet@test.cd'));
    }

    public function test_recapitulatif_quotidien_sur_whatsapp_et_echec_sans_blocage(): void
    {
        Mail::fake();
        Http::fake(['graph.facebook.com/*' => Http::response(['error' => ['message' => 'Template name does not exist', 'code' => 132001]], 404)]);
        $commercial = $this->user('commercial', ['telephone' => '243810000003', 'notifications_whatsapp' => true, 'notifications_email' => false]);
        $t = Tiers::create(['nom' => 'Client X', 'commercial_id' => $commercial->id]);
        Relance::create(['tiers_id' => $t->id, 'libelle' => 'Rappeler', 'echeance' => today(), 'user_id' => $commercial->id]);

        // Un refus de Meta ne fait pas échouer la commande
        $this->artisan('erp:rappels')->assertSuccessful();
        Http::assertSent(fn ($req) => $req['to'] === '243810000003' && str_contains($req['template']['components'][0]['parameters'][1]['text'], 'RELANCES À FAIRE : Client X : Rappeler'));
        Mail::assertNothingSent();
    }

    public function test_preferences_et_message_de_test(): void
    {
        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.Y']]], 200)]);
        $u = $this->user('commercial');
        $this->actingAs($u);
        $this->post('/securite/notifications', ['notifications_whatsapp' => 1, 'telephone' => ''])->assertSessionHasErrors('telephone');
        $this->post('/securite/notifications', ['notifications_whatsapp' => 1, 'telephone' => '081 000 0004'])->assertSessionHasErrors('telephone');
        $this->post('/securite/whatsapp-test')->assertSessionHasErrors('telephone');
        $this->post('/securite/notifications', ['notifications_whatsapp' => 1, 'notifications_email' => 1, 'telephone' => '+243 81 000 0004'])->assertSessionHasNoErrors();
        $this->assertSame('243810000004', $u->fresh()->telephone);
        $this->assertTrue($u->fresh()->notifications_whatsapp);
        $this->get('/securite')->assertOk()->assertSee('+243810000004');
        $this->post('/securite/whatsapp-test')->assertSessionHas('ok');
        Http::assertSent(fn ($req) => $req['to'] === '243810000004');

        // Mode journal : rien ne part vers Meta
        config(['services.whatsapp.mode' => 'log']);
        Http::fake();
        $this->post('/securite/whatsapp-test')->assertSessionHas('ok');
        Http::assertNothingSent();
    }
}
