<?php

namespace Tests\Feature;

use App\Models\AppareilPush;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Tiers;
use App\Models\User;
use App\Support\Messagerie;
use App\Support\Push;
use Database\Seeders\ReferenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Messagerie interne : annonces de la direction, réponses, conversations privées, groupes, pièces jointes, notifications. */
class MessagerieTest extends TestCase
{
    use RefreshDatabase;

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
    }

    public function test_la_direction_publie_une_annonce_que_tout_le_monde_lit_et_a_laquelle_chacun_repond(): void
    {
        $dir = $this->compte('direction', 'Remy');
        $paul = $this->compte('commercial', 'Paul');
        $marie = $this->compte('financier', 'Marie');
        $annonces = Messagerie::annonces();

        // Un commercial ne peut pas publier d'annonce
        $this->actingAs($paul)->post("/messagerie/{$annonces->id}/messages", ['texte' => 'Salut tout le monde'])->assertSessionHasErrors('texte');
        $this->assertSame(0, Message::count());

        // La direction publie : tout le monde a 1 non lu
        $this->actingAs($dir)->post("/messagerie/{$annonces->id}/messages", ['texte' => 'Réunion lundi 8 h 30.'])->assertRedirect();
        $annonce = Message::firstOrFail();
        $this->assertSame(1, Messagerie::nonLus($paul));
        $this->assertSame(1, Messagerie::nonLus($marie));
        $this->assertSame(0, Messagerie::nonLus($dir));
        Mail::assertSentCount(2); // annonce envoyée aussi par e-mail (préférence par défaut)

        // Paul lit (la page marque comme lu) puis répond sous l'annonce
        $this->actingAs($paul)->get('/messagerie')->assertOk()->assertSee('Réunion lundi 8 h 30.');
        $this->assertSame(0, Messagerie::nonLus($paul));
        $this->actingAs($paul)->post("/messagerie/{$annonces->id}/messages", ['texte' => 'Bien noté', 'parent_id' => $annonce->id])->assertRedirect();
        $this->assertSame($annonce->id, Message::latest('id')->first()->parent_id);
        // Marie voit la réponse de Paul sous l'annonce
        $this->actingAs($marie)->get('/messagerie')->assertSee('Bien noté');
    }

    public function test_une_conversation_privee_reste_entre_les_deux_personnes(): void
    {
        $dir = $this->compte('direction', 'Remy');
        $paul = $this->compte('commercial', 'Paul');
        $marie = $this->compte('financier', 'Marie');

        $this->actingAs($paul)->post('/messagerie/prive', ['user_id' => $dir->id])->assertRedirect();
        $c = Conversation::where('type', 'prive')->firstOrFail();
        // La même conversation dans l'autre sens : pas de doublon
        $this->actingAs($dir)->post('/messagerie/prive', ['user_id' => $paul->id])->assertRedirect('/messagerie/'.$c->id);
        $this->assertSame(1, Conversation::where('type', 'prive')->count());

        $this->actingAs($paul)->post("/messagerie/{$c->id}/messages", ['texte' => 'Le client X veut une remise'])->assertRedirect();
        $this->assertSame(1, Messagerie::nonLus($dir));
        $this->assertSame(0, Messagerie::nonLus($marie));

        // Marie ne voit ni la page, ni le fil par l'API, ni ne peut écrire
        $this->actingAs($marie)->get('/messagerie/'.$c->id)->assertForbidden();
        $this->actingAs($marie)->post("/messagerie/{$c->id}/messages", ['texte' => 'intrusion'])->assertForbidden();
        Sanctum::actingAs($marie);
        $this->getJson('/api/messagerie/'.$c->id)->assertForbidden();
        $this->getJson('/api/messagerie')->assertOk()->assertJsonMissing(['titre' => 'Paul']);
    }

    public function test_seule_la_direction_cree_un_groupe_et_les_personnes_retirees_ne_le_voient_plus(): void
    {
        $dir = $this->compte('direction', 'Remy');
        $paul = $this->compte('commercial', 'Paul');
        $jean = $this->compte('commercial', 'Jean');
        $marie = $this->compte('financier', 'Marie');

        $this->actingAs($paul)->post('/messagerie/groupes', ['nom' => 'Commerciaux', 'membres' => [$jean->id]])->assertForbidden();
        $this->actingAs($dir)->post('/messagerie/groupes', ['nom' => 'Commerciaux', 'membres' => [$paul->id, $jean->id]])->assertRedirect();
        $g = Conversation::where('type', 'groupe')->firstOrFail();
        $this->assertEqualsCanonicalizing([$dir->id, $paul->id, $jean->id], $g->membres()->pluck('users.id')->all());

        $this->actingAs($jean)->post("/messagerie/{$g->id}/messages", ['texte' => 'Objectif de la semaine ?'])->assertRedirect();
        $this->assertSame(1, Messagerie::nonLus($paul));
        $this->actingAs($marie)->get('/messagerie/'.$g->id)->assertForbidden();

        // Jean est retiré du groupe
        $this->actingAs($dir)->post('/messagerie/groupes/'.$g->id, ['nom' => 'Commerciaux terrain', 'membres' => [$paul->id]])->assertRedirect();
        $this->actingAs($jean)->get('/messagerie/'.$g->id)->assertForbidden();
        $this->assertSame('Commerciaux terrain', $g->fresh()->nom);
    }

    public function test_piece_jointe_et_fiche_jointe_protegees_et_suppression(): void
    {
        $dir = $this->compte('direction', 'Remy');
        $paul = $this->compte('commercial', 'Paul');
        $marie = $this->compte('financier', 'Marie');
        $t = Tiers::create(['type' => 'prospect', 'nom' => 'Hôtel Fleuve', 'commercial_id' => $paul->id]);
        $c = Messagerie::prive($dir, $paul);

        // Fiches proposées : celles que la recherche autorise
        $this->actingAs($dir)->getJson('/messagerie/fiches?q=Fleuve')->assertOk()->assertJsonFragment(['id' => '/prospects/'.$t->id, 'nom' => 'Hôtel Fleuve']);
        // Un lien extérieur est refusé
        $this->actingAs($dir)->post("/messagerie/{$c->id}/messages", ['texte' => 'Voir', 'lien' => '//pirate.example/x'])->assertSessionHasErrors('lien');

        $this->actingAs($dir)->post("/messagerie/{$c->id}/messages", [
            'texte' => 'Le devis pour ce client', 'lien' => '/prospects/'.$t->id, 'lien_titre' => 'Hôtel Fleuve',
            'fichier' => UploadedFile::fake()->create('devis.pdf', 120, 'application/pdf'),
        ])->assertRedirect();
        $m = Message::firstOrFail();
        $this->assertSame('Hôtel Fleuve', $m->lien_titre);
        Storage::assertExists($m->fichier);
        $this->actingAs($paul)->get("/messagerie/messages/{$m->id}/fichier")->assertOk();
        $this->actingAs($marie)->get("/messagerie/messages/{$m->id}/fichier")->assertNotFound();
        // Un exécutable est refusé
        $this->actingAs($dir)->post("/messagerie/{$c->id}/messages", ['fichier' => UploadedFile::fake()->create('virus.exe', 10)])->assertSessionHasErrors('fichier');
        // Un message vide est refusé
        $this->actingAs($dir)->post("/messagerie/{$c->id}/messages", ['texte' => '   '])->assertSessionHasErrors('texte');

        // Paul ne peut pas supprimer le message de la direction ; l'auteur, si
        $this->actingAs($paul)->post("/messagerie/messages/{$m->id}/supprimer")->assertForbidden();
        $fichier = $m->fichier;
        $this->actingAs($dir)->post("/messagerie/messages/{$m->id}/supprimer")->assertRedirect();
        $m->refresh();
        $this->assertNotNull($m->supprime_le);
        $this->assertNull($m->texte);
        Storage::assertMissing($fichier);
    }

    public function test_le_telephone_recoit_une_notification_sans_le_contenu_et_ouvre_la_conversation(): void
    {
        $dir = $this->compte('direction', 'Remy');
        $paul = $this->compte('commercial', 'Paul');
        AppareilPush::create(['user_id' => $paul->id, 'type' => 'expo', 'jeton' => 'ExponentPushToken[abc]', 'empreinte' => hash('sha256', 'ExponentPushToken[abc]')]);
        $c = Messagerie::prive($dir, $paul);

        Sanctum::actingAs($dir);
        $this->postJson("/api/messagerie/{$c->id}/messages", ['texte' => 'Passe au bureau à 15 h, confidentiel'])->assertCreated()->assertJsonPath('mien', true);
        Http::assertSent(fn ($q) => $q->data()[0]['body'] === 'Nouveau message · touchez pour ouvrir'
            && $q->data()[0]['data']['cible'] === ['nom' => 'conversation', 'id' => $c->id]
            && ! str_contains(json_encode($q->data()), 'confidentiel'));

        // L'API mobile : liste avec non lus, puis le fil marque comme lu
        Sanctum::actingAs($paul);
        $this->getJson('/api/messagerie')->assertOk()->assertJsonPath('non_lus', 1)->assertJsonPath('direction', false)
            ->assertJsonPath('conversations.0.titre', 'Annonces')->assertJsonPath('conversations.1.titre', 'Remy');
        $this->getJson('/api/messagerie/'.$c->id)->assertOk()->assertJsonPath('messages.0.texte', 'Passe au bureau à 15 h, confidentiel')
            ->assertJsonPath('conversation.peut_ecrire', true);
        $this->getJson('/api/messagerie')->assertJsonPath('non_lus', 0);
        // La cloche du mobile renvoie vers la conversation
        $this->postJson("/api/messagerie/{$c->id}/messages", ['texte' => 'J\'arrive'])->assertCreated();
        Sanctum::actingAs($dir);
        $this->getJson('/api/notifications')->assertJsonFragment(['cible' => ['nom' => 'conversation', 'id' => $c->id]]);
    }

    public function test_message_vocal_web_et_mobile(): void
    {
        $paul = $this->compte('commercial', 'Paul');
        $marie = $this->compte('financier', 'Marie');
        $c = Messagerie::prive($paul, $marie);

        $this->actingAs($paul)->post("/messagerie/{$c->id}/messages", ['vocal' => UploadedFile::fake()->create('enregistrement.webm', 30, 'audio/webm'), 'duree' => 65])->assertRedirect();
        $m = Message::firstOrFail();
        $this->assertSame('vocal', $m->genre);
        $this->assertSame(65, $m->duree);
        $this->assertSame('Message vocal (1:05)', $m->apercu());
        Storage::assertExists($m->fichier);
        $this->actingAs($marie)->get("/messagerie/messages/{$m->id}/fichier?voir=1")->assertOk();
        $this->actingAs($marie)->get("/messagerie/{$c->id}")->assertOk()->assertSee('<audio', false);

        // Un fichier qui n'est pas du son est refusé comme vocal
        $this->actingAs($paul)->post("/messagerie/{$c->id}/messages", ['vocal' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')])->assertSessionHasErrors('vocal');

        // Mobile : le fichier part sous « justificatif » avec genre=vocal
        Sanctum::actingAs($marie);
        $r = $this->withHeaders(['Accept' => 'application/json'])->post("/api/messagerie/{$c->id}/messages", ['justificatif' => UploadedFile::fake()->create('vocal.m4a', 20, 'audio/mp4'), 'genre' => 'vocal', 'duree' => 4])->assertCreated();
        $this->assertSame('vocal', $r->json('genre'));
        $this->assertSame(4, $r->json('duree'));
        $this->assertStringContainsString('/messagerie/fichier-signe/', $r->json('fichier.url'));
    }

    public function test_sondage_vote_unique_ou_multiple_et_cloture(): void
    {
        $dir = $this->compte('direction', 'Remy');
        $paul = $this->compte('commercial', 'Paul');
        $marie = $this->compte('financier', 'Marie');
        $annonces = Messagerie::annonces();

        // Seule la direction lance un sondage dans les annonces ; il faut deux réponses au moins
        $this->actingAs($paul)->post("/messagerie/{$annonces->id}/messages", ['sondage' => ['question' => 'Date du séminaire ?', 'options' => ['Lundi', 'Mardi']]])->assertSessionHasErrors('texte');
        $this->actingAs($dir)->post("/messagerie/{$annonces->id}/messages", ['sondage' => ['question' => 'Date ?', 'options' => ['Lundi', ' ', 'lundi']]])->assertSessionHasErrors('sondage.options');
        $this->actingAs($dir)->post("/messagerie/{$annonces->id}/messages", ['sondage' => ['question' => 'Date du séminaire ?', 'options' => ['Lundi', 'Mardi', 'Jeudi', '']]])->assertRedirect();
        $m = Message::where('genre', 'sondage')->firstOrFail();
        $s = $m->sondage;
        $this->assertCount(3, $s->options);
        $this->assertSame('Sondage : Date du séminaire ?', $m->apercu());
        [$lundi, $mardi] = [$s->options[0]->id, $s->options[1]->id];

        // Un seul choix
        $this->actingAs($paul)->post("/messagerie/sondages/{$s->id}/voter", ['options' => [$lundi, $mardi]])->assertSessionHasErrors('options');
        $this->actingAs($paul)->post("/messagerie/sondages/{$s->id}/voter", ['options' => [$lundi]])->assertRedirect();
        $this->actingAs($marie)->post("/messagerie/sondages/{$s->id}/voter", ['options' => [$mardi]])->assertRedirect();
        // Paul change d'avis
        $this->actingAs($paul)->post("/messagerie/sondages/{$s->id}/voter", ['options' => [$mardi]])->assertRedirect();
        $res = Messagerie::resultats($s->fresh(), $paul);
        $this->assertSame(2, $res['votants']);
        $this->assertSame([0, 2, 0], array_column($res['options'], 'voix'));
        $this->assertSame(100, $res['options'][1]['pourcentage']);
        $this->assertTrue($res['options'][1]['mien']);
        $this->assertFalse($res['peut_clore']);

        // Seul l'auteur clôt ; ensuite on ne vote plus
        $this->actingAs($paul)->post("/messagerie/sondages/{$s->id}/clore")->assertForbidden();
        $this->actingAs($dir)->post("/messagerie/sondages/{$s->id}/clore")->assertRedirect();
        $this->actingAs($marie)->post("/messagerie/sondages/{$s->id}/voter", ['options' => [$lundi]])->assertSessionHasErrors('options');
        $this->actingAs($marie)->get('/messagerie')->assertOk()->assertSee('Date du séminaire ?')->assertSee('Sondage clos');

        // Sondage à choix multiples dans une conversation privée, par l'API
        $c = Messagerie::prive($paul, $marie);
        Sanctum::actingAs($paul);
        $r = $this->postJson("/api/messagerie/{$c->id}/messages", ['sondage' => ['question' => 'Fournitures ?', 'options' => ['Papier', 'Encre', 'Agrafes'], 'multiple' => true]])->assertCreated();
        $sid = $r->json('sondage.id');
        $opts = array_column($r->json('sondage.options'), 'id');
        Sanctum::actingAs($marie);
        $this->postJson("/api/messagerie/sondages/{$sid}/voter", ['options' => [$opts[0], $opts[2]]])->assertOk()->assertJsonPath('votants', 1)->assertJsonPath('options.2.mien', true);

        // Hors de la conversation : interdit
        $tiers = $this->compte('chef_projet', 'Jean');
        Sanctum::actingAs($tiers);
        $this->postJson("/api/messagerie/sondages/{$sid}/voter", ['options' => [$opts[0]]])->assertForbidden();
    }

    public function test_reactions_et_lu_par(): void
    {
        $dir = $this->compte('direction', 'Remy');
        $paul = $this->compte('commercial', 'Paul');
        $marie = $this->compte('financier', 'Marie');
        $annonces = Messagerie::annonces($dir);
        $m = Messagerie::envoyer($dir, $annonces, ['texte' => 'Inventaire vendredi.']);

        // Personne n'a encore lu
        $this->assertSame(['lus' => 0, 'total' => 2, 'noms' => []], Messagerie::lecture($m, Messagerie::lecteurs($annonces)));
        $this->actingAs($paul)->get('/messagerie')->assertOk();
        $this->assertSame(['lus' => 1, 'total' => 2, 'noms' => ['Paul']], Messagerie::lecture($m, Messagerie::lecteurs($annonces)));
        $this->actingAs($dir)->get('/messagerie')->assertOk()->assertSee('Lu par 1 sur 2');

        // Réactions : ajout puis retrait ; emoji hors liste refusé
        $this->actingAs($paul)->post("/messagerie/messages/{$m->id}/reagir", ['emoji' => '👍'])->assertRedirect();
        $this->actingAs($marie)->post("/messagerie/messages/{$m->id}/reagir", ['emoji' => '👍'])->assertRedirect();
        $this->actingAs($paul)->post("/messagerie/messages/{$m->id}/reagir", ['emoji' => '🤡'])->assertSessionHasErrors('emoji');
        $this->assertSame([['emoji' => '👍', 'nombre' => 2, 'mien' => true, 'noms' => ['Vous', 'Marie']]], Messagerie::reactions($m->fresh('reactions.user'), $paul));
        Sanctum::actingAs($paul);
        $this->postJson("/api/messagerie/messages/{$m->id}/reagir", ['emoji' => '👍'])->assertOk()->assertJsonPath('reactions.0.nombre', 1)->assertJsonPath('reactions.0.mien', false);

        // Conversation privée : « Vu » quand l'autre a ouvert
        $c = Messagerie::prive($paul, $marie);
        $p = Messagerie::envoyer($paul, $c, ['texte' => 'Tu as le devis ?']);
        $this->getJson("/api/messagerie/{$c->id}")->assertOk()->assertJsonPath('messages.0.lecture.lus', 0);
        Sanctum::actingAs($marie);
        $this->getJson("/api/messagerie/{$c->id}")->assertOk()->assertJsonPath('messages.0.lecture', null);
        Sanctum::actingAs($paul);
        $this->getJson("/api/messagerie/{$c->id}")->assertOk()->assertJsonPath('messages.0.lecture.lus', 1);
        $this->assertNotNull($p->id);
    }
}
