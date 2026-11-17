<?php

namespace Tests\Feature;

use App\Mail\MessageErp;
use App\Models\Compte;
use App\Models\Demande;
use App\Models\Facture;
use App\Models\Projet;
use App\Models\Relance;
use App\Models\Tiers;
use App\Models\User;
use App\Support\AlerteErreur;
use App\Support\Caisse;
use App\Support\Connexion;
use App\Support\DeuxFacteurs;
use App\Support\Vente;
use Database\Seeders\ReferenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class SecuriteEtNotificationsTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP';

    protected function setUp(): void
    {
        parent::setUp();
        ReferenceSeeder::semer();
    }

    private function user(string $role, bool $deuxFacteurs = true): User
    {
        $u = User::create(['name' => ucfirst($role), 'email' => "$role@test.cd", 'password' => 'motdepasse1', 'role' => $role]);
        if ($deuxFacteurs && DeuxFacteurs::obligatoire($u)) {
            $u->forceFill(['deux_facteurs_secret' => encrypt(self::SECRET), 'deux_facteurs_actif_le' => now()])->save();
        }

        return $u->fresh();
    }

    private function codeActuel(): string
    {
        return DeuxFacteurs::code(self::SECRET, intdiv(time(), 30));
    }

    public function test_totp_conforme_au_vecteur_de_la_rfc_6238(): void
    {
        // Vecteur de test officiel : secret "12345678901234567890", t = 59 s → 94287082 (8 chiffres) → 287082 sur 6 chiffres
        $this->assertSame('287082', DeuxFacteurs::code('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', 1));
    }

    public function test_un_code_ne_peut_pas_etre_rejoue_et_les_codes_de_secours_servent_une_fois(): void
    {
        $u = $this->user('financier');
        $code = $this->codeActuel();
        $this->assertTrue(DeuxFacteurs::valider($u, $code));
        $this->assertFalse(DeuxFacteurs::valider($u->fresh(), $code), 'le même code ne doit pas servir deux fois');

        $codes = DeuxFacteurs::nouveauxCodesSecours($u);
        $this->assertCount(8, $codes);
        $this->assertTrue(DeuxFacteurs::valider($u->fresh(), strtolower($codes[0])));
        $this->assertFalse(DeuxFacteurs::valider($u->fresh(), $codes[0]));
        $this->assertTrue(DeuxFacteurs::valider($u->fresh(), $codes[1]));
    }

    public function test_les_profils_sensibles_doivent_activer_la_double_authentification(): void
    {
        $sans = $this->user('direction', false);
        $this->actingAs($sans)->get('/tresorerie')->assertRedirect('/securite');
        $this->actingAs($sans)->get('/securite')->assertOk();
        $this->post('/securite/desactiver', ['password' => 'motdepasse1'])->assertForbidden();

        // Facultative pour un commercial
        $commercial = $this->user('commercial');
        $this->actingAs($commercial)->get('/')->assertOk();
    }

    public function test_codes_faux_verrouillent_le_compte_meme_avec_le_bon_mot_de_passe(): void
    {
        $this->user('admin');
        for ($i = 0; $i < 5; $i++) {
            $this->post('/connexion', ['email' => 'admin@test.cd', 'password' => 'motdepasse1'])->assertRedirect('/connexion/code');
            $this->post('/connexion/code', ['code' => '000000']);
        }
        $this->assertTrue(User::first()->verrou_jusqua->isFuture());
        [$u, $erreur] = Connexion::tenter('admin@test.cd', 'motdepasse1');
        $this->assertNull($u);
        $this->assertSame(Connexion::MSG_ATTENDRE, $erreur); // message neutre, sans durée ni nombre d'essais
        // Et la 11e tentative de la minute est de toute façon bloquée par la limite anti-attaque
        $this->post('/connexion', ['email' => 'admin@test.cd', 'password' => 'motdepasse1'])->assertStatus(429);
        $this->assertGuest();
    }

    public function test_api_mobile_demande_le_code(): void
    {
        $this->user('financier');
        $this->postJson('/api/connexion', ['email' => 'financier@test.cd', 'password' => 'motdepasse1'])->assertStatus(422)->assertJsonPath('code_requis', true);
        $this->postJson('/api/connexion', ['email' => 'financier@test.cd', 'password' => 'motdepasse1', 'code' => '000000'])->assertStatus(422);
        $this->postJson('/api/connexion', ['email' => 'financier@test.cd', 'password' => 'motdepasse1', 'code' => $this->codeActuel()])->assertOk()->assertJsonStructure(['token']);

        $this->user('direction', false);
        $this->postJson('/api/connexion', ['email' => 'direction@test.cd', 'password' => 'motdepasse1'])->assertStatus(422)->assertJsonMissingPath('token');
    }

    public function test_administrateur_reinitialise_la_double_authentification(): void
    {
        $admin = $this->user('admin');
        $financier = $this->user('financier');
        $this->actingAs($admin)->post("/admin/utilisateurs/{$financier->id}/reinitialiser-2fa")->assertRedirect();
        $this->assertNull($financier->fresh()->deux_facteurs_actif_le);
        $this->post("/admin/utilisateurs/{$admin->id}/reinitialiser-2fa")->assertStatus(422);
    }

    public function test_notifications_des_demandes_et_des_jalons(): void
    {
        Mail::fake();
        $chef = $this->user('chef_projet');
        $direction = $this->user('direction');
        $financier = $this->user('financier');
        $admin = $this->user('admin');
        $admin->update(['notifications_email' => false]);
        $projet = Projet::create(['nom' => 'Chantier', 'chef_id' => $chef->id, 'statut' => 'En cours']);

        $this->actingAs($chef)->post('/demandes', ['montant' => 900, 'devise' => 'USD', 'motif' => 'Ciment', 'projet_id' => $projet->id]);
        Mail::assertSent(MessageErp::class, fn ($m) => $m->hasTo('direction@test.cd') && str_contains($m->sujet, 'à valider'));
        Mail::assertNotSent(MessageErp::class, fn ($m) => $m->hasTo('admin@test.cd'));

        $this->actingAs($direction)->post('/demandes/'.Demande::first()->id.'/decision', ['decision' => 'Approuvée']);
        Mail::assertSent(MessageErp::class, fn ($m) => $m->hasTo('chef_projet@test.cd') && str_contains($m->sujet, 'approuvée'));
        Mail::assertSent(MessageErp::class, fn ($m) => $m->hasTo('financier@test.cd') && str_contains($m->sujet, 'décaisser'));

        $jalon = $projet->jalons()->create(['nom' => 'Livraison', 'montant' => 500]);
        $this->actingAs($chef)->post("/jalons/{$jalon->id}/atteint");
        Mail::assertSent(MessageErp::class, fn ($m) => $m->hasTo('financier@test.cd') && str_contains($m->sujet, 'Jalon atteint'));
    }

    public function test_recapitulatif_quotidien(): void
    {
        Mail::fake();
        $commercial = $this->user('commercial');
        $financier = $this->user('financier');
        $this->user('chef_projet'); // rien à signaler : aucun e-mail
        $t = Tiers::create(['nom' => 'Client X', 'type' => 'client', 'commercial_id' => $commercial->id]);
        Relance::create(['tiers_id' => $t->id, 'libelle' => 'Rappeler', 'echeance' => today()->subDay(), 'user_id' => $commercial->id]);
        $this->actingAs($financier);
        Vente::facturer(['tiers_id' => $t->id, 'devise' => 'USD', 'date' => today()->subDays(40)->toDateString(), 'echeance' => today()->subDays(10)->toDateString()], [['designation' => 'Prestation', 'quantite' => 1, 'prix' => 300]]);

        $this->artisan('erp:rappels')->assertSuccessful();
        Mail::assertSent(MessageErp::class, fn ($m) => $m->hasTo('commercial@test.cd') && isset($m->blocs['Relances à faire']) && ! isset($m->blocs['Factures en retard']));
        Mail::assertSent(MessageErp::class, fn ($m) => $m->hasTo('financier@test.cd') && isset($m->blocs['Factures en retard']));
        Mail::assertNotSent(MessageErp::class, fn ($m) => $m->hasTo('chef_projet@test.cd'));
    }

    public function test_pdf_et_envoi_au_client(): void
    {
        Mail::fake();
        $financier = $this->user('financier');
        $t = Tiers::create(['nom' => 'Société Éléphant', 'type' => 'client', 'email' => 'client@exemple.cd']);
        $compte = Compte::create(['nom' => 'Caisse', 'type' => 'caisse', 'devise' => 'USD']);
        $this->actingAs($financier);
        $f = Vente::facturer(['tiers_id' => $t->id, 'devise' => 'USD'], [['designation' => 'Câblage réseau', 'quantite' => 2, 'prix' => 150]]);
        $op = Caisse::payerFacture($f, $compte, 100, today()->toDateString(), 'Espèces');

        foreach (["/factures/{$f->id}/pdf", "/recus/{$op->id}/pdf"] as $url) {
            $r = $this->get($url)->assertOk()->assertHeader('Content-Type', 'application/pdf');
            $this->assertStringStartsWith('%PDF', $r->getContent());
        }
        $this->post("/factures/{$f->id}/envoyer", ['email' => 'client@exemple.cd'])->assertRedirect()->assertSessionHas('ok');
        Mail::assertSent(MessageErp::class, fn ($m) => $m->hasTo('client@exemple.cd') && $m->nomPdf === "Facture-{$f->numero}.pdf" && str_starts_with($m->pdf, '%PDF'));
        $this->assertDatabaseHas('journal', ['entite' => 'facture', 'entite_id' => $f->id, 'detail' => 'client@exemple.cd']);

        // Le commercial ne peut ni télécharger ni envoyer une facture
        $this->actingAs($this->user('commercial'))->get("/factures/{$f->id}/pdf")->assertForbidden();
    }

    public function test_la_connexion_ne_revele_pas_si_un_compte_existe(): void
    {
        $this->user('commercial');
        [, $inconnu] = Connexion::tenter('personne@test.cd', 'nimporte');
        [, $faux] = Connexion::tenter('commercial@test.cd', 'nimporte');
        $this->assertSame($inconnu, $faux);
        // Après 5 essais, même réponse pour une adresse inconnue que pour un compte réel verrouillé
        for ($i = 0; $i < 5; $i++) {
            Connexion::tenter('personne@test.cd', 'x');
            Connexion::tenter('commercial@test.cd', 'x');
        }
        [, $a] = Connexion::tenter('personne@test.cd', 'x');
        [, $b] = Connexion::tenter('commercial@test.cd', 'motdepasse1');
        $this->assertSame(Connexion::MSG_ATTENDRE, $a);
        $this->assertSame($a, $b);
        // Pages : rien sur la politique de sécurité, en-têtes de protection, pas de version du serveur
        $page = $this->get('/connexion');
        $page->assertDontSee('6 chiffres')->assertDontSee('direction')->assertHeader('X-Frame-Options', 'DENY')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertFalse($page->headers->has('X-Powered-By'));
        $this->get('/page-inexistante')->assertNotFound()->assertSee('Page introuvable')->assertDontSee('Laravel')->assertDontSee('Symfony');
    }

    public function test_les_scripts_en_ligne_exigent_le_jeton_de_la_page(): void
    {
        User::create(['name' => 'Admin', 'email' => 'admin@test.cd', 'password' => 'motdepasse1', 'role' => 'admin']);
        $r = $this->get('/connexion')->assertOk();
        preg_match("/script-src 'self' 'nonce-([A-Za-z0-9_-]+)'/", $r->headers->get('Content-Security-Policy'), $m);
        $this->assertNotEmpty($m, 'La politique CSP doit exiger un jeton pour les scripts en ligne.');
        preg_match('/script-src[^;]*/', $r->headers->get('Content-Security-Policy'), $directive);
        $this->assertStringNotContainsString('unsafe-inline', $directive[0]);
        // Chaque script en ligne de la page porte le jeton de cette réponse, et lui seul
        preg_match_all('/<script(?![^>]*\bsrc=)([^>]*)>/', $r->getContent(), $scripts);
        $this->assertNotEmpty($scripts[1]);
        foreach ($scripts[1] as $attributs) {
            $this->assertStringContainsString('nonce="'.$m[1].'"', $attributs);
        }
        // Jeton aléatoire de 144 bits (une nouvelle valeur à chaque requête en production)
        $this->assertGreaterThanOrEqual(24, strlen($m[1]));
    }

    public function test_adresse_de_sante_pour_la_surveillance(): void
    {
        $r = $this->getJson('/api/sante')->assertOk()->assertExactJson(['statut' => 'ok']);
        $this->assertStringContainsString('no-store', $r->headers->get('Cache-Control'));
    }

    public function test_une_erreur_grave_previent_les_administrateurs_une_fois_par_heure(): void
    {
        Mail::fake();
        User::create(['name' => 'Admin', 'email' => 'admin@test.cd', 'password' => 'motdepasse1', 'role' => 'admin']);
        User::create(['name' => 'Caisse', 'email' => 'caisse@test.cd', 'password' => 'motdepasse1', 'role' => 'financier']);
        $erreur = new \RuntimeException('Connexion à la base perdue');

        // Hors production : rien n'est envoyé
        AlerteErreur::signaler($erreur);
        Mail::assertNothingSent();

        $this->app['env'] = 'production';
        AlerteErreur::signaler($erreur);
        AlerteErreur::signaler($erreur); // la même erreur dans l'heure : pas de second e-mail
        Mail::assertSent(MessageErp::class, 1);
        Mail::assertSent(MessageErp::class, fn ($m) => $m->hasTo('admin@test.cd') && $m->sujet === 'Erreur sur le serveur');
        Mail::assertNotSent(MessageErp::class, fn ($m) => $m->hasTo('caisse@test.cd'));
        // Une autre erreur est signalée
        AlerteErreur::signaler(new \LogicException('Autre problème'));
        Mail::assertSent(MessageErp::class, 2);
        $this->app['env'] = 'testing';
    }
}
