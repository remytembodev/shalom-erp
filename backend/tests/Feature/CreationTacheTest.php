<?php

namespace Tests\Feature;

use App\Mail\MessageErp;
use App\Models\Phase;
use App\Models\Projet;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Création de tâches par le chef de projet, sur le web et depuis le mobile : seulement sur les projets qu'il dirige. */
class CreationTacheTest extends TestCase
{
    use RefreshDatabase;

    private function compte(string $role, string $n = ''): User
    {
        return User::create(['name' => "Compte $role$n", 'email' => "$role$n@test.cd", 'password' => 'motdepasse1', 'role' => $role]);
    }

    public function test_le_chef_ajoute_des_taches_a_son_projet_depuis_le_mobile(): void
    {
        $chef = $this->compte('chef_projet');
        $tech = $this->compte('technicien');
        $p = Projet::create(['nom' => 'Chantier A', 'chef_id' => $chef->id, 'statut' => 'En cours']);
        $phase = Phase::create(['projet_id' => $p->id, 'nom' => 'Pose']);

        Mail::fake();
        Sanctum::actingAs($chef);
        $fiche = $this->getJson("/api/projets/{$p->id}")->assertOk()->assertJsonPath('modifiable', true);
        $this->assertContains($tech->id, collect($fiche->json('equipe'))->pluck('id'));
        $this->assertSame('Pose', $fiche->json('phases.0.nom'));

        $this->postJson("/api/projets/{$p->id}/taches", ['titre' => 'Tirage câbles', 'responsable_id' => $tech->id, 'phase_id' => $phase->id,
            'echeance' => today()->addWeek()->toDateString(), 'priorite' => 'Haute'])->assertCreated();
        $t = $p->taches()->firstOrFail();
        $this->assertSame([$tech->id, $phase->id, 'Haute'], [$t->responsable_id, $t->phase_id, $t->priorite]);

        // Le technicien la retrouve dans ses tâches et a été prévenu
        Mail::assertSent(MessageErp::class, fn ($m) => $m->hasTo($tech->email) && str_contains($m->sujet, 'Tirage câbles'));
        Sanctum::actingAs($tech);
        $titres = collect($this->getJson('/api/mes-taches')->assertOk()->json('groupes'))->pluck('taches')->flatten(1)->pluck('titre')->all();
        $this->assertSame(['Tirage câbles'], $titres);
    }

    public function test_pas_de_creation_hors_de_ses_projets_ni_pour_le_technicien(): void
    {
        $chef = $this->compte('chef_projet');
        $autreChef = $this->compte('chef_projet', '2');
        $tech = $this->compte('technicien');
        $sien = Projet::create(['nom' => 'Chantier A', 'chef_id' => $chef->id, 'statut' => 'En cours']);
        $autre = Projet::create(['nom' => 'Chantier B', 'chef_id' => $autreChef->id, 'statut' => 'En cours']);
        $phaseAutre = Phase::create(['projet_id' => $autre->id, 'nom' => 'Étude']);
        $inactif = $this->compte('technicien', '2');
        $inactif->update(['actif' => false]);

        Sanctum::actingAs($chef);
        $this->postJson("/api/projets/{$autre->id}/taches", ['titre' => 'X', 'priorite' => 'Normale'])->assertForbidden();
        // Phase d'un autre projet, compte désactivé : refusés
        $this->postJson("/api/projets/{$sien->id}/taches", ['titre' => 'X', 'priorite' => 'Normale', 'phase_id' => $phaseAutre->id])->assertStatus(422);
        $this->postJson("/api/projets/{$sien->id}/taches", ['titre' => 'X', 'priorite' => 'Normale', 'responsable_id' => $inactif->id])->assertStatus(422);

        // Sur le web, même règle
        $this->actingAs($chef)->post("/projets/{$autre->id}/taches", ['titre' => 'X', 'priorite' => 'Normale'])->assertForbidden();
        $this->actingAs($chef)->post("/projets/{$sien->id}/taches", ['titre' => 'Étude', 'priorite' => 'Normale'])->assertSessionHasNoErrors();

        Sanctum::actingAs($tech);
        $this->postJson("/api/projets/{$sien->id}/taches", ['titre' => 'X', 'priorite' => 'Normale'])->assertForbidden();
        $this->assertSame(['Étude'], $sien->taches()->pluck('titre')->all());
        $this->assertSame(0, $autre->taches()->count());
    }
}
