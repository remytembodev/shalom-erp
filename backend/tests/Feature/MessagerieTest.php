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
}
