<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\EspaceClientApiController;
use App\Mail\MessageErp;
use App\Models\Actualite;
use App\Models\CompteClient;
use App\Models\Document;
use App\Models\Message;
use App\Models\Phase;
use App\Models\Projet;
use App\Models\Tache;
use App\Models\Tiers;
use App\Models\User;
use App\Support\Erp;
use App\Support\EspaceClient;
use App\Support\Push;
use Database\Seeders\ReferenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Espace client : invitation, connexion dans l'application seulement, isolation entre clients, étapes, actualités, documents, échanges. */
class EspaceClientTest extends TestCase
{
    use RefreshDatabase;

    private User $dir;

    private User $chef;

    private function compte(string $role, string $nom): User
    {
        $u = User::create(['name' => $nom, 'email' => strtolower($nom).'@test.cd', 'password' => 'motdepasse1', 'role' => $role]);
        $u->forceFill(['deux_facteurs_secret' => encrypt('JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP'), 'deux_facteurs_actif_le' => now(), 'confidentialite_acceptee_le' => now()])->save();

        return $u;
    }

    protected function setUp(): void
    {
        parent::setUp();
        ReferenceSeeder::semer();
        Mail::fake();
        Storage::fake();
        Http::fake([Push::EXPO_URL => Http::response(['data' => [['status' => 'ok', 'id' => 'x']]])]);
        $this->dir = $this->compte('direction', 'Remy');
        $this->chef = $this->compte('chef_projet', 'Chef');
    }

    /** Client avec un projet en deux phases et un compte client actif. */
    private function clientAvecProjet(string $nom, string $email): array
    {
        $t = Tiers::create(['type' => 'client', 'nom' => $nom]);
        $p = Projet::create(['nom' => "Chantier $nom", 'tiers_id' => $t->id, 'chef_id' => $this->chef->id, 'statut' => 'En cours', 'devise' => 'USD', 'montant' => 10000]);
        $f1 = Phase::create(['projet_id' => $p->id, 'nom' => 'Fondations']);
        $f2 = Phase::create(['projet_id' => $p->id, 'nom' => 'Toiture']);
        Tache::create(['projet_id' => $p->id, 'phase_id' => $f1->id, 'titre' => 'Coffrage interne', 'statut' => 'Terminé']);
        Tache::create(['projet_id' => $p->id, 'phase_id' => $f1->id, 'titre' => 'Coulage', 'statut' => 'Terminé']);
        Tache::create(['projet_id' => $p->id, 'phase_id' => $f2->id, 'titre' => 'Charpente', 'statut' => 'En cours']);
        Tache::create(['projet_id' => $p->id, 'phase_id' => $f2->id, 'titre' => 'Tuiles', 'statut' => 'À faire']);
        $c = CompteClient::create(['tiers_id' => $t->id, 'name' => "Contact $nom", 'email' => $email, 'password' => 'clientpass1', 'actif' => true]);
        $c->forceFill(['active_le' => now(), 'confidentialite_acceptee_le' => now()])->save();

        return [$t, $p, $c];
    }

    /** Appel de l'API comme depuis le téléphone : aucune session web (les gardes gardent sinon l'utilisateur du test précédent). */
    private function api(): static
    {
        $this->app['auth']->forgetGuards();

        return $this;
    }

    private function lienInvitation(string $email): string
    {
        $lien = null;
        Mail::assertSent(MessageErp::class, function (MessageErp $m) use ($email, &$lien) {
            if ($m->hasTo($email) && str_contains((string) $m->lien, '/espace-client/invitation/')) {
                $lien = $m->lien;
            }

            return true;
        });
        $this->assertNotNull($lien, 'Aucun lien d\'invitation envoyé');

        return parse_url($lien, PHP_URL_PATH);
    }

    public function test_invitation_activation_et_connexion_du_client(): void
    {
        $t = Tiers::create(['type' => 'client', 'nom' => 'Hôtel Fleuve', 'commercial_id' => $this->dir->id]);
        $p = Projet::create(['nom' => 'Wifi hôtel', 'tiers_id' => $t->id, 'chef_id' => $this->chef->id, 'statut' => 'En cours']);

        // L'adresse d'un collègue est refusée
        $this->actingAs($this->dir, 'web')->post("/prospects/{$t->id}/comptes-clients", ['nom' => 'X', 'email' => 'chef@test.cd'])->assertSessionHasErrors('email');
        $this->actingAs($this->dir, 'web')->post("/prospects/{$t->id}/comptes-clients", ['nom' => 'Jean Client', 'email' => 'Jean@Hotel.cd'])->assertSessionHasNoErrors();
        $c = CompteClient::where('email', 'jean@hotel.cd')->firstOrFail();
        $this->assertSame('Invité', $c->etat());
        $chemin = $this->lienInvitation('jean@hotel.cd');
        $this->actingAs($this->dir, 'web')->get("/prospects/{$t->id}")->assertOk()->assertSee('Jean Client')->assertSee('Invité');

        // Sans connexion : le lien affiche le formulaire ; la politique de confidentialité est obligatoire
        auth()->guard('web')->logout();
        $this->get($chemin)->assertOk()->assertSee('Activer mon espace');
        $this->post($chemin, ['password' => 'nouveau-mdp1', 'password_confirmation' => 'nouveau-mdp1'])->assertSessionHasErrors('accepte');
        // L'activation ne connecte pas sur le web : la page renvoie vers l'application
        $this->post($chemin, ['password' => 'nouveau-mdp1', 'password_confirmation' => 'nouveau-mdp1', 'accepte' => '1'])->assertRedirect('/espace-client');
        $this->assertGuest();
        $this->assertSame('Actif', $c->fresh()->etat());
        $this->get('/espace-client')->assertOk()->assertSee('application');
        // Le lien ne sert qu'une fois
        $this->get($chemin)->assertOk()->assertSee('Lien plus valable');

        // Plus de portail web : les anciennes adresses mènent à la page de l'application
        $this->get('/espace-client/connexion')->assertRedirect('/espace-client');
        $this->get("/espace-client/projets/{$p->id}")->assertRedirect('/espace-client');

        // La page de connexion du personnel refuse le client et l'envoie vers l'application
        $this->post('/connexion', ['email' => 'jean@hotel.cd', 'password' => 'nouveau-mdp1'])->assertSessionHasErrors('email');
        $this->assertGuest();

        // Connexion dans l'application : jeton client, un seul projet visible
        $this->api()->postJson('/api/connexion', ['email' => 'jean@hotel.cd', 'password' => 'mauvais'])->assertStatus(422);
        $jeton = $this->api()->postJson('/api/connexion', ['email' => 'jean@hotel.cd', 'password' => 'nouveau-mdp1'])->assertOk()->assertJsonPath('type', 'client')->json('token');
        $this->getJson('/api/client/projets', ['Authorization' => "Bearer $jeton"])->assertOk()->assertJsonPath('projets.0.nom', 'Wifi hôtel');

        // Le lien de téléchargement réglé par l'administration apparaît sur la page et dans l'invitation
        Erp::definir('lien_application', 'https://exemple.cd/app.apk');
        $this->get('/espace-client')->assertOk()->assertSee('https://exemple.cd/app.apk');
    }

    public function test_le_client_ne_voit_ni_les_ecrans_du_personnel_ni_les_projets_des_autres(): void
    {
        [, $pA, $cA] = $this->clientAvecProjet('Alpha', 'a@alpha.cd');
        [, $pB, $cB] = $this->clientAvecProjet('Beta', 'b@beta.cd');
        $docB = Document::create(['projet_id' => $pB->id, 'nom' => 'Plan B.pdf', 'fichier' => 'documents/planb.pdf', 'visible_client' => true]);
        Storage::put('documents/planb.pdf', 'pdf');
        $docInterne = Document::create(['projet_id' => $pA->id, 'nom' => 'Coûts internes.xlsx', 'fichier' => 'documents/couts.xlsx', 'visible_client' => false]);

        // Tentative de connexion sur le web : refusée, aucun écran du personnel
        $this->post('/connexion', ['email' => 'a@alpha.cd', 'password' => 'clientpass1'])->assertSessionHasErrors('email');
        $this->get('/')->assertRedirect('/connexion');
        $this->get("/projets/{$pA->id}")->assertRedirect('/connexion');

        // Jeton mobile du client : refusé sur toute l'API du personnel
        $jeton = $this->api()->postJson('/api/connexion', ['email' => 'a@alpha.cd', 'password' => 'clientpass1'])->assertOk()->assertJsonPath('type', 'client')->json('token');
        $h = ['Authorization' => "Bearer $jeton"];
        $r = $this->getJson("/api/client/projets/{$pA->id}", $h)->assertOk();
        $this->assertStringNotContainsString('Coffrage interne', $r->getContent());
        $this->assertStringNotContainsString('Coûts internes', $r->getContent());
        $this->assertStringContainsString('Fondations', $r->getContent());
        $this->get(EspaceClientApiController::signe('document', $docInterne->id, $cA))->assertNotFound();

        // Un projet caché disparaît
        $pA->update(['visible_client' => false]);
        $this->getJson("/api/client/projets/{$pA->id}", $h)->assertNotFound();
        $pA->update(['visible_client' => true]);

        $this->getJson('/api/moi', $h)->assertForbidden();
        $this->getJson('/api/projets', $h)->assertForbidden();
        $this->getJson('/api/messagerie', $h)->assertForbidden();
        $this->getJson('/api/client/projets', $h)->assertOk()->assertJsonCount(1, 'projets')->assertJsonPath('projets.0.id', $pA->id);
        $this->getJson("/api/client/projets/{$pB->id}", $h)->assertNotFound();
        $this->getJson("/api/client/projets/{$pB->id}/echanges", $h)->assertNotFound();

        // Jeton du personnel : refusé sur l'API client
        $jetonStaff = $this->dir->createToken('t')->plainTextToken;
        $this->api()->getJson('/api/client/projets', ['Authorization' => "Bearer $jetonStaff"])->assertForbidden();

        // Lien signé : lié au compte, ne s'ouvre pas pour le projet d'un autre client
        $signe = EspaceClientApiController::signe('document', $docB->id, $cA);
        $this->get($signe)->assertNotFound();
        $this->get(EspaceClientApiController::signe('document', $docB->id, $cB))->assertOk();
        $this->get(str_replace('signature=', 'signature=x', $signe))->assertForbidden();

        // Compte coupé : plus d'accès, le jeton est retiré
        $this->actingAs($this->dir, 'web')->post("/comptes-clients/{$cA->id}/activer", ['actif' => 0])->assertRedirect();
        $this->api()->getJson('/api/client/projets', $h)->assertUnauthorized();
    }

    public function test_etapes_actualites_finances_et_notification_du_client(): void
    {
        [$t, $p, $c] = $this->clientAvecProjet('Gamma', 'g@gamma.cd');
        $etapes = EspaceClient::etapes($p->load(['phases', 'taches']));
        $this->assertSame(['terminee', 'en_cours'], array_column($etapes, 'etat'));
        $this->assertSame('Toiture', EspaceClient::etapeActuelle($etapes)['nom']);

        // Le chef publie une actualité avec photos : le client est prévenu par e-mail
        $this->actingAs($this->chef, 'web')->post("/projets/{$p->id}/actualites", ['texte' => 'La charpente est posée.', 'photos' => [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.jpg')]])
            ->assertSessionHasNoErrors();
        $a = Actualite::firstOrFail();
        $this->assertCount(2, $a->photos);
        Mail::assertSent(MessageErp::class, fn ($m) => $m->hasTo('g@gamma.cd') && str_contains($m->sujet, 'Nouvelles de votre projet'));
        $this->actingAs($this->chef, 'web')->get("/projets/{$p->id}")->assertOk()->assertSee('La charpente est posée.')->assertSee('Espace client');

        // Un commercial sans droit sur le projet ne publie pas
        $this->actingAs($this->compte('commercial', 'Paul'), 'web')->post("/projets/{$p->id}/actualites", ['texte' => 'x'])->assertForbidden();

        // Le client voit l'actualité et ses photos dans l'application
        $jeton = $c->createToken('m', ['client'])->plainTextToken;
        $r = $this->api()->getJson("/api/client/projets/{$p->id}", ['Authorization' => "Bearer $jeton"])->assertOk()
            ->assertJsonPath('etape_actuelle.nom', 'Toiture')->assertJsonPath('actualites.0.texte', 'La charpente est posée.')
            ->assertJsonPath('finances.contrat', 10000);
        $this->assertStringNotContainsString('Coffrage', $r->getContent());
        $this->get($r->json('actualites.0.photos.0'))->assertOk();

        // Le document devient visible du client quand l'équipe le décide
        $d = Document::create(['projet_id' => $p->id, 'nom' => 'PV de réception.pdf', 'fichier' => 'documents/pv.pdf']);
        Storage::put('documents/pv.pdf', 'pdf');
        $this->get(EspaceClientApiController::signe('document', $d->id, $c))->assertNotFound();
        $this->actingAs($this->chef, 'web')->post("/documents/{$d->id}/visible-client", ['visible' => 1])->assertRedirect();
        $this->get(EspaceClientApiController::signe('document', $d->id, $c))->assertOk();
        $this->api()->getJson("/api/client/projets/{$p->id}", ['Authorization' => "Bearer $jeton"])->assertOk()->assertJsonPath('documents.0.nom', 'PV de réception.pdf');
    }

    public function test_echanges_entre_le_client_et_l_equipe(): void
    {
        [$t, $p, $c] = $this->clientAvecProjet('Delta', 'd@delta.cd');

        // Le client écrit depuis l'application : le chef de projet et la direction sont prévenus
        $jeton = $c->createToken('m', ['client'])->plainTextToken;
        $h = ['Authorization' => "Bearer $jeton"];
        $this->api()->postJson("/api/client/projets/{$p->id}/echanges", ['texte' => 'Quand posez-vous les tuiles ?'], $h)->assertOk();
        $m = Message::firstOrFail();
        $this->assertNull($m->user_id);
        $this->assertSame($c->id, $m->compte_client_id);
        Mail::assertSent(MessageErp::class, fn ($x) => $x->hasTo('chef@test.cd') && str_contains($x->sujet, 'Message du client'));

        // L'équipe lit le fil dans la messagerie et répond ; le client est prévenu
        $conv = $m->conversation;
        $this->assertSame('client', $conv->type);
        $this->actingAs($this->chef, 'web')->get("/messagerie/{$conv->id}")->assertOk()->assertSee('Quand posez-vous les tuiles ?')->assertSee('Contact Delta');
        $this->actingAs($this->chef, 'web')->post("/messagerie/{$conv->id}/messages", ['texte' => 'Lundi prochain.'])->assertRedirect();
        Mail::assertSent(MessageErp::class, fn ($x) => $x->hasTo('d@delta.cd') && str_contains($x->sujet, 'Réponse de Chef'));
        $this->assertSame([$p->id => 1], EspaceClient::nonLus($c));

        // Le client lit puis répond avec une photo
        $this->api()->getJson("/api/client/projets/{$p->id}/echanges", $h)->assertOk()->assertSee('Lundi prochain.');
        $this->assertSame([], EspaceClient::nonLus($c));
        $this->api()->post("/api/client/projets/{$p->id}/echanges", ['texte' => 'Merci', 'justificatif' => UploadedFile::fake()->image('mur.jpg')], $h + ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('message.moi', true);
        $fil = $this->getJson("/api/client/projets/{$p->id}/echanges", $h)->assertOk()->assertJsonCount(3, 'messages');
        $this->assertSame('Chef', $fil->json('messages.1.auteur'));
        $this->get($fil->json('messages.2.fichier.lien'))->assertOk();

        // Un collègue qui n'est pas membre ne lit pas ce fil ; la direction ouvre les échanges depuis la fiche projet
        $this->actingAs($this->compte('commercial', 'Paul'), 'web')->get("/messagerie/{$conv->id}")->assertForbidden();
        $this->actingAs($this->dir, 'web')->post("/projets/{$p->id}/echanges")->assertRedirect("/messagerie/{$conv->id}");
    }

    public function test_mot_de_passe_oublie_et_changement(): void
    {
        [, , $c] = $this->clientAvecProjet('Epsilon', 'e@eps.cd');
        // Même réponse que l'adresse existe ou non
        $this->post('/espace-client/mot-de-passe-oublie', ['email' => 'inconnu@x.cd'])->assertSessionHas('ok');
        Mail::assertNothingSent();
        $this->post('/espace-client/mot-de-passe-oublie', ['email' => 'e@eps.cd'])->assertSessionHas('ok');
        $chemin = $this->lienInvitation('e@eps.cd');
        $this->get($chemin)->assertOk()->assertSee('Nouveau mot de passe')->assertDontSee('politique de confidentialité</a> et je');
        $this->post($chemin, ['password' => 'autre-mdp-22', 'password_confirmation' => 'autre-mdp-22'])->assertRedirect('/espace-client')->assertSessionHas('ok');
        $jeton = $this->api()->postJson('/api/connexion', ['email' => 'e@eps.cd', 'password' => 'autre-mdp-22'])->assertOk()->json('token');

        // Changement depuis Mon compte dans l'application : nouveau jeton, l'ancien ne sert plus
        $h = ['Authorization' => "Bearer $jeton"];
        $this->postJson('/api/client/mot-de-passe', ['actuel' => 'faux', 'password' => 'troisieme-3', 'password_confirmation' => 'troisieme-3'], $h)->assertStatus(422);
        $nouveau = $this->api()->postJson('/api/client/mot-de-passe', ['actuel' => 'autre-mdp-22', 'password' => 'troisieme-3', 'password_confirmation' => 'troisieme-3'], $h)->assertOk()->json('token');
        $this->api()->getJson('/api/client/projets', $h)->assertUnauthorized();
        $this->api()->getJson('/api/client/moi', ['Authorization' => "Bearer $nouveau"])->assertOk()->assertSee('e@eps.cd');
    }
}
