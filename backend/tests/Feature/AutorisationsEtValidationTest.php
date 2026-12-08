<?php

namespace Tests\Feature;

use App\Models\Projet;
use App\Models\Tiers;
use App\Models\User;
use Database\Seeders\ReferenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Priorité 4 de la revue : autorisations par Policies, validation partagée web / mobile. */
class AutorisationsEtValidationTest extends TestCase
{
    use RefreshDatabase;

    private function compte(string $role, string $n = ''): User
    {
        $u = User::create(['name' => "Compte $role$n", 'email' => "$role$n@test.cd", 'password' => 'motdepasse1', 'role' => $role]);
        $u->forceFill(['deux_facteurs_secret' => encrypt('JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP'), 'deux_facteurs_actif_le' => now()])->save();

        return $u;
    }

    protected function setUp(): void
    {
        parent::setUp();
        ReferenceSeeder::semer();
    }

    public function test_les_policies_appliquent_les_regles_des_modeles(): void
    {
        $commercial = $this->compte('commercial');
        $autre = $this->compte('commercial', '2');
        $direction = $this->compte('direction');
        $t = Tiers::create(['type' => 'prospect', 'nom' => 'Hôtel', 'commercial_id' => $commercial->id]);
        $p = Projet::create(['nom' => 'Wifi', 'tiers_id' => $t->id, 'montant' => 100, 'devise' => 'USD', 'debut' => today(), 'statut' => 'En cours']);

        // Même verdict par la Policy et par le modèle, pour chaque profil
        foreach ([$commercial, $autre, $direction] as $u) {
            $this->assertSame($t->visiblePar($u), Gate::forUser($u)->allows('view', $t));
            $this->assertSame($t->modifiablePar($u), Gate::forUser($u)->allows('update', $t));
            $this->assertSame($p->financesVisiblesPar($u), $u->can('voirFinances', $p));
        }
        $this->assertTrue($commercial->can('update', $t));
        $this->assertFalse($autre->can('view', $t));

        // Refus identique sur le web et sur le mobile
        $this->actingAs($autre)->get("/prospects/{$t->id}")->assertForbidden();
        Sanctum::actingAs($autre);
        $this->getJson("/api/prospects/{$t->id}")->assertForbidden();
    }

    public function test_la_fiche_tiers_est_validee_et_normalisee_de_la_meme_facon_partout(): void
    {
        $commercial = $this->compte('commercial');
        $autre = $this->compte('commercial', '2');
        Sanctum::actingAs($commercial);
        $this->postJson('/api/prospects', ['nom' => 'Clinique', 'telephone' => '+243 81 000 01 02', 'email' => 'Contact@Clinique.CD', 'commercial_id' => $autre->id])
            ->assertCreated();
        $t = Tiers::where('nom', 'Clinique')->firstOrFail();
        $this->assertSame('+243810000102', $t->telephone);
        $this->assertSame('contact@clinique.cd', $t->email);
        $this->assertSame('prospect', $t->type);
        $this->assertSame($commercial->id, $t->commercial_id); // un commercial ne s'attribue pas la fiche d'un autre

        $this->postJson('/api/prospects', ['nom' => '', 'email' => 'pas-un-email'])->assertStatus(422)->assertJsonValidationErrors(['nom', 'email']);
        $this->actingAs($commercial)->post('/prospects', ['type' => 'inconnu', 'nom' => 'X'])->assertSessionHasErrors('type');
    }
}
