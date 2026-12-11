<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Les en-têtes X-Forwarded-Prefix et X-Forwarded-Host envoyés par un visiteur
 * ne doivent jamais se retrouver dans les liens générés par l'application.
 */
class ProxysDeConfianceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Sans aucun compte, /connexion renvoie vers l'installation : il faut une application déjà installée
        User::create(['name' => 'Admin', 'email' => 'admin@test.cd', 'password' => 'motdepasse1', 'role' => 'admin']);
    }

    public function test_le_prefixe_transmis_est_ignore(): void
    {
        $reponse = $this->withHeaders(['X-Forwarded-Prefix' => '//exemple-attaquant.test'])->get('/connexion');

        $reponse->assertOk();
        $this->assertStringNotContainsString('exemple-attaquant.test', $reponse->getContent());

        // Une redirection produit une adresse complète : elle ne doit pas partir vers l'attaquant
        $redirection = $this->withHeaders(['X-Forwarded-Prefix' => '//exemple-attaquant.test'])->get('/');
        $redirection->assertRedirect();
        $this->assertStringNotContainsString('exemple-attaquant.test', (string) $redirection->headers->get('Location'));
    }

    public function test_l_hote_transmis_est_ignore(): void
    {
        $reponse = $this->withHeaders(['X-Forwarded-Host' => 'exemple-attaquant.test'])->get('/connexion');

        $reponse->assertOk();
        $this->assertStringNotContainsString('exemple-attaquant.test', $reponse->getContent());

        $redirection = $this->withHeaders(['X-Forwarded-Host' => 'exemple-attaquant.test'])->get('/');
        $redirection->assertRedirect();
        $this->assertStringNotContainsString('exemple-attaquant.test', (string) $redirection->headers->get('Location'));
    }

    public function test_le_protocole_https_du_proxy_reste_reconnu(): void
    {
        $this->withHeaders(['X-Forwarded-Proto' => 'https'])->get('/connexion');

        $this->assertTrue(request()->isSecure());
    }
}
