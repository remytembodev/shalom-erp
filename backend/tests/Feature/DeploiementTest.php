<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DeploiementTest extends TestCase
{
    use RefreshDatabase;

    public function test_les_adresses_de_deploiement_exigent_le_jeton(): void
    {
        // Sans jeton configuré, les adresses n'existent pas
        config(['app.deploy_token' => null]);
        $this->postJson('/api/deploiement')->assertNotFound();
        $this->postJson('/api/deploiement', [], ['X-Deploy-Token' => ''])->assertNotFound();

        config(['app.deploy_token' => 'un-jeton-de-test-assez-long-123']);
        $this->postJson('/api/deploiement')->assertNotFound();
        $this->postJson('/api/deploiement', [], ['X-Deploy-Token' => 'mauvais'])->assertNotFound();
        $this->getJson('/api/planificateur?jeton=mauvais')->assertNotFound();

        $this->postJson('/api/deploiement', [], ['X-Deploy-Token' => 'un-jeton-de-test-assez-long-123'])->assertOk()->assertJsonPath('ok', true);
        // Utilisable aussi depuis un navigateur, pour une installation manuelle
        $this->getJson('/api/deploiement?jeton=mauvais')->assertNotFound();
        $this->getJson('/api/deploiement?jeton=un-jeton-de-test-assez-long-123')->assertOk()->assertJsonPath('migrations.0', 'INFO  Nothing to migrate.');
        $this->assertDatabaseHas('categories', ['nom' => 'Loyer']);
        // Le récapitulatif part une seule fois par jour, au premier appel après 7 h
        $this->travelTo(today()->setTime(6, 30));
        $this->getJson('/api/planificateur?jeton=un-jeton-de-test-assez-long-123')->assertOk()->assertJsonPath('fait', []);
        $this->travelTo(today()->setTime(8, 5));
        $this->getJson('/api/planificateur?jeton=un-jeton-de-test-assez-long-123')->assertOk()->assertJsonPath('fait.0', 'récapitulatif quotidien');
        $this->getJson('/api/planificateur?jeton=un-jeton-de-test-assez-long-123')->assertOk()->assertJsonPath('fait', []);
        $this->travelBack();

        // Un jeton trop court est refusé même s'il correspond
        config(['app.deploy_token' => 'court']);
        $this->postJson('/api/deploiement', [], ['X-Deploy-Token' => 'court'])->assertNotFound();
    }
}
