<?php

namespace Tests\Feature;

use App\Models\Categorie;
use App\Models\Compte;
use App\Models\Courrier;
use App\Models\Operation;
use App\Models\Phase;
use App\Models\Projet;
use App\Models\User;
use App\Support\Erp;
use Database\Seeders\ReferenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Corrections après enregistrement : projet d'une opération, informations d'un courrier, phases d'un projet. */
class ModificationsTest extends TestCase
{
    use RefreshDatabase;

    private function compte(string $role, string $n = ''): User
    {
        $u = User::create(['name' => "Compte $role$n", 'email' => "$role$n@test.cd", 'password' => 'motdepasse1', 'role' => $role]);
        // Double authentification déjà activée (obligatoire pour certains profils)
        $u->forceFill(['deux_facteurs_secret' => encrypt('JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP'), 'deux_facteurs_actif_le' => now()])->save();

        return $u;
    }

    public function test_operation_imputee_a_un_projet_a_la_saisie_puis_reimputee(): void
    {
        ReferenceSeeder::semer();
        Storage::fake();
        $financier = $this->compte('financier');
        $caisse = Compte::create(['nom' => 'Caisse', 'type' => 'caisse', 'devise' => 'USD', 'solde_initial' => 1000]);
        $a = Projet::create(['nom' => 'Chantier A', 'statut' => 'En cours']);
        $b = Projet::create(['nom' => 'Chantier B', 'statut' => 'En cours']);
        $cat = Categorie::where('sens', 'depense')->value('id');

        $this->actingAs($financier)->get('/tresorerie')->assertOk()->assertSee('Projet concerné')->assertSee('Aucun projet (frais généraux)');
        $this->post('/tresorerie/operations', ['date' => today()->toDateString(), 'compte_id' => $caisse->id, 'sens' => 'sortie', 'montant' => '40',
            'categorie_id' => $cat, 'libelle' => 'Câbles', 'projet_id' => $a->id, 'poste' => 'Matériel',
            'justificatif' => UploadedFile::fake()->create('recu.pdf', 20, 'application/pdf')])->assertSessionHasNoErrors();
        $o = Operation::firstOrFail();
        $this->assertSame([$a->id, 'Matériel'], [$o->projet_id, $o->poste]);

        // Erreur de projet : la caisse ne corrige pas elle-même ; l'administrateur corrige sans toucher au montant
        $this->post("/tresorerie/operations/{$o->id}/projet", ['projet_id' => $b->id, 'poste' => 'Transport'])->assertForbidden();
        $this->actingAs($this->compte('admin'))->post("/tresorerie/operations/{$o->id}/projet", ['projet_id' => $b->id, 'poste' => 'Transport'])->assertSessionHasNoErrors();
        $this->assertSame([$b->id, 'Transport', 40.0], [$o->fresh()->projet_id, $o->fresh()->poste, (float) $o->fresh()->montant]);
        $this->post("/tresorerie/operations/{$o->id}/projet", ['projet_id' => ''])->assertSessionHasNoErrors();
        $this->assertNull($o->fresh()->projet_id);
        $this->assertNull($o->fresh()->poste);

        // Réservé à l'administrateur
        $this->actingAs($this->compte('commercial'))->post("/tresorerie/operations/{$o->id}/projet", ['projet_id' => $a->id])->assertForbidden();
    }

    public function test_un_courrier_enregistre_peut_etre_corrige(): void
    {
        $secretaire = $this->compte('secretariat');
        $projet = Projet::create(['nom' => 'Chantier A', 'statut' => 'En cours']);
        $this->actingAs($secretaire)->post('/courriers', ['sens' => 'entrant', 'date' => today()->toDateString(), 'correspondant' => 'Mairie',
            'objet' => 'Autorisatoin de travaux', 'type' => 'Lettre'])->assertRedirect();
        $c = Courrier::firstOrFail();
        $numero = $c->numero;

        $this->get("/courriers/{$c->id}")->assertOk()->assertSee('Modifier le courrier');
        $this->post("/courriers/{$c->id}/modifier", ['date' => today()->subDay()->toDateString(), 'correspondant' => 'Mairie de Matadi',
            'objet' => 'Autorisation de travaux', 'type' => 'Courrier officiel', 'reference_externe' => 'MAT/2026/118', 'projet_id' => $projet->id])
            ->assertRedirect("/courriers/{$c->id}");
        $c->refresh();
        $this->assertSame(['Autorisation de travaux', 'Mairie de Matadi', 'MAT/2026/118', $projet->id, $numero, 'entrant'],
            [$c->objet, $c->correspondant, $c->reference_externe, $c->projet_id, $c->numero, $c->sens]);
        $this->assertSame('modification', $c->annotations()->latest('id')->value('type'));
        $this->get("/courriers/{$c->id}")->assertSee('Informations modifiées');

        // Depuis le mobile : mêmes règles
        Sanctum::actingAs($secretaire);
        $fiche = $this->getJson("/api/courriers/{$c->id}")->assertOk()->assertJsonPath('modifiable', true)->assertJsonPath('correspondant_libre', 'Mairie de Matadi');
        $this->postJson("/api/courriers/{$c->id}/modifier", ['date' => $fiche->json('date'), 'type' => 'Lettre', 'correspondant' => 'Mairie de Matadi',
            'objet' => 'Autorisation de travaux (rectifiée)', 'reference_externe' => 'MAT/2026/118', 'projet_id' => $projet->id])->assertOk()->assertJsonPath('modifie', ['objet', 'type']);
        $this->assertSame([$projet->id, 'Autorisation de travaux (rectifiée)'], [$c->fresh()->projet_id, $c->fresh()->objet]);
        Sanctum::actingAs($this->compte('technicien', '9'));
        $this->postJson("/api/courriers/{$c->id}/modifier", ['date' => $fiche->json('date'), 'type' => 'Lettre', 'correspondant' => 'X', 'objet' => 'X'])->assertForbidden();

        // Sans correspondant : refusé ; sans droit d'écriture : interdit
        $this->actingAs($secretaire, 'web')->post("/courriers/{$c->id}/modifier", ['date' => today()->toDateString(), 'objet' => 'X', 'type' => 'Lettre'])->assertSessionHasErrors('correspondant');
        $this->actingAs($this->compte('technicien'))->post("/courriers/{$c->id}/modifier", ['date' => today()->toDateString(), 'correspondant' => 'X', 'objet' => 'X', 'type' => 'Lettre'])->assertForbidden();
    }

    public function test_une_phase_se_renomme_et_se_supprime_sans_perdre_ses_taches(): void
    {
        $chef = $this->compte('chef_projet');
        $autreChef = $this->compte('chef_projet', '2');
        $p = Projet::create(['nom' => 'Chantier A', 'chef_id' => $chef->id, 'statut' => 'En cours']);
        $ph = Phase::create(['projet_id' => $p->id, 'nom' => 'Etudes']);
        $t = $p->taches()->create(['titre' => 'Relevé', 'phase_id' => $ph->id, 'priorite' => 'Normale']);

        $this->actingAs($chef)->get("/projets/{$p->id}")->assertOk()->assertSee('Modifier la phase Etudes');
        $this->post("/phases/{$ph->id}", ['nom' => 'Études'])->assertSessionHasNoErrors();
        $this->assertSame('Études', $ph->fresh()->nom);

        $this->actingAs($autreChef)->post("/phases/{$ph->id}", ['nom' => 'Piraté'])->assertForbidden();
        $this->actingAs($autreChef)->post("/phases/{$ph->id}/supprimer")->assertForbidden();

        // Le chef renomme, mais ne supprime pas : c'est l'administrateur qui supprime, et qui peut rétablir
        $this->actingAs($chef)->post("/phases/{$ph->id}/supprimer")->assertForbidden();
        $admin = $this->compte('admin');
        $this->actingAs($admin)->post("/phases/{$ph->id}/supprimer")->assertSessionHasNoErrors();
        $this->assertNull(Phase::find($ph->id));
        $this->assertNull($t->fresh()->phase_id);
        $this->get("/projets/{$p->id}")->assertSee('Phases supprimées');
        $this->post("/phases/{$ph->id}/retablir")->assertSessionHasNoErrors();
        $this->assertSame('Études', Phase::find($ph->id)?->nom);
        $this->assertSame($ph->id, $t->fresh()->phase_id);
        $this->actingAs($chef)->post("/phases/{$ph->id}/retablir")->assertForbidden();
    }

    public function test_deconnexion_apres_inactivite(): void
    {
        $u = $this->compte('commercial');
        Erp::definir('inactivite_minutes', '20');

        $this->actingAs($u)->get('/')->assertOk()->assertSee('name="inactivite" content="20"', false);
        $this->travel(15)->minutes();
        $this->get('/activite')->assertNoContent();      // activité signalée par le navigateur : le compteur repart
        $this->travel(15)->minutes();
        $this->get('/')->assertOk();                      // 15 minutes depuis la dernière action : toujours connecté
        $this->travel(21)->minutes();
        $this->get('/prospects')->assertRedirect('/connexion')->assertSessionHasErrors('email');
        $this->assertGuest();

        // L'application mobile reçoit la durée dans le profil
        $sans2fa = User::create(['name' => 'Technicien', 'email' => 'tech@test.cd', 'password' => 'motdepasse1', 'role' => 'technicien']);
        $this->postJson('/api/connexion', ['email' => $sans2fa->email, 'password' => 'motdepasse1'])->assertOk()->assertJsonPath('utilisateur.inactivite', 20);
    }
}
