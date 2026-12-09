<?php

namespace Tests\Feature;

use App\Models\Interaction;
use App\Models\Journal;
use App\Models\Tiers;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Correction d'un échange (appel, visite…) déjà enregistré sur une fiche prospect ou client. */
class ModifierEchangeTest extends TestCase
{
    use RefreshDatabase;

    private function compte(string $role, string $n = ''): User
    {
        $u = User::create(['name' => "Compte $role$n", 'email' => "$role$n@test.cd", 'password' => 'motdepasse1', 'role' => $role]);
        $u->forceFill(['deux_facteurs_secret' => encrypt('JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP'), 'deux_facteurs_actif_le' => now()])->save();

        return $u;
    }

    public function test_l_auteur_corrige_son_echange_et_l_ancien_texte_reste_au_journal(): void
    {
        $commercial = $this->compte('commercial');
        $t = Tiers::create(['type' => 'prospect', 'nom' => 'Hôtel Fleuve', 'commercial_id' => $commercial->id]);
        $i = $t->interactions()->create(['type' => 'Appel', 'date' => today()->toDateString(), 'compte_rendu' => 'Rappeler lundi', 'user_id' => $commercial->id]);

        $this->actingAs($commercial)->get("/prospects/{$t->id}")->assertOk()->assertSee('Modifier l&#039;échange', false);
        $this->post("/interactions/{$i->id}", ['type' => 'Visite', 'date' => today()->subDay()->toDateString(), 'compte_rendu' => 'Visite faite, devis demandé'])
            ->assertRedirect()->assertSessionHas('ok', 'Échange modifié.');

        $i->refresh();
        $this->assertSame(['Visite', 'Visite faite, devis demandé', today()->subDay()->toDateString()], [$i->type, $i->compte_rendu, $i->date->toDateString()]);
        $this->assertTrue(Journal::where('entite', 'interactions')->where('entite_id', $i->id)->where('detail', 'like', '%Rappeler lundi%')->exists());

        // Pas de date dans le futur
        $this->post("/interactions/{$i->id}", ['type' => 'Appel', 'date' => today()->addDay()->toDateString(), 'compte_rendu' => 'x'])->assertSessionHasErrors('date');
    }

    public function test_un_collegue_ne_corrige_pas_l_echange_d_un_autre_mais_l_administrateur_oui(): void
    {
        $auteur = $this->compte('commercial', '1');
        $collegue = $this->compte('direction');
        $admin = $this->compte('admin');
        $t = Tiers::create(['type' => 'client', 'nom' => 'Banque Sud', 'commercial_id' => $auteur->id]);
        $i = $t->interactions()->create(['type' => 'Appel', 'date' => today()->toDateString(), 'compte_rendu' => 'Premier appel', 'user_id' => $auteur->id]);
        $d = ['type' => 'Appel', 'date' => today()->toDateString(), 'compte_rendu' => 'Texte changé'];

        $this->actingAs($collegue)->get("/prospects/{$t->id}")->assertOk()->assertDontSee('Modifier l&#039;échange', false);
        $this->post("/interactions/{$i->id}", $d)->assertForbidden();
        $this->assertSame('Premier appel', $i->fresh()->compte_rendu);

        $this->actingAs($admin)->post("/interactions/{$i->id}", $d)->assertRedirect();
        $this->assertSame('Texte changé', $i->fresh()->compte_rendu);
    }

    public function test_correction_depuis_l_application_mobile(): void
    {
        $commercial = $this->compte('commercial');
        $autre = $this->compte('direction');
        $t = Tiers::create(['type' => 'prospect', 'nom' => 'Pharmacie Lac', 'commercial_id' => $commercial->id]);
        $mien = $t->interactions()->create(['type' => 'Appel', 'date' => today()->toDateString(), 'compte_rendu' => 'Mon appel', 'user_id' => $commercial->id]);
        $sien = $t->interactions()->create(['type' => 'Visite', 'date' => today()->toDateString(), 'compte_rendu' => 'Sa visite', 'user_id' => $autre->id]);

        Sanctum::actingAs($commercial);
        $fiche = $this->getJson("/api/prospects/{$t->id}")->assertOk()->json('interactions');
        $drapeaux = collect($fiche)->pluck('modifiable', 'id');
        $this->assertTrue($drapeaux[$mien->id]);
        $this->assertFalse($drapeaux[$sien->id]);

        $this->postJson("/api/interactions/{$mien->id}", ['type' => 'Message', 'date' => today()->toDateString(), 'compte_rendu' => 'Message WhatsApp envoyé'])->assertOk();
        $this->assertSame(['Message', 'Message WhatsApp envoyé'], [$mien->fresh()->type, $mien->fresh()->compte_rendu]);
        $this->postJson("/api/interactions/{$sien->id}", ['type' => 'Visite', 'date' => today()->toDateString(), 'compte_rendu' => 'x'])->assertForbidden();
        $this->assertInstanceOf(Interaction::class, $sien->fresh());
    }
}
