<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\Categorie;
use App\Models\Cloture;
use App\Models\Compte;
use App\Models\Demande;
use App\Models\Facture;
use App\Models\Journal;
use App\Models\Modele;
use App\Models\MouvementStock;
use App\Models\Operation;
use App\Models\Projet;
use App\Models\Tiers;
use App\Models\User;
use App\Support\Permissions;
use App\Support\Stock;
use App\Support\Vente;
use Database\Seeders\ReferenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Pour l'administrateur, aucune action n'est définitive : il annule et rétablit.
 * Les autres profils ne corrigent pas eux-mêmes : ils lui signalent l'erreur.
 */
class RetoursAdministrateurTest extends TestCase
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

    public function test_un_decaissement_annule_par_erreur_est_retabli_avec_sa_demande(): void
    {
        $admin = $this->compte('admin');
        $financier = $this->compte('financier');
        $caisse = Compte::create(['nom' => 'Caisse', 'type' => 'caisse', 'devise' => 'USD', 'solde_initial' => 1000]);
        $demande = Demande::create(['date' => today(), 'demandeur_id' => $this->compte('chef_projet')->id, 'montant' => 100, 'devise' => 'USD',
            'motif' => 'Câbles', 'statut' => 'Approuvée', 'categorie_id' => Categorie::where('sens', 'depense')->value('id')]);
        $this->actingAs($financier)->post("/demandes/{$demande->id}/payer", ['compte_id' => $caisse->id])->assertSessionHasNoErrors();
        $op = Operation::findOrFail($demande->fresh()->operation_id);

        $this->actingAs($admin)->post("/tresorerie/operations/{$op->id}/annuler", ['motif' => 'Saisie en double'])->assertSessionHasNoErrors();
        $this->assertEquals(1000, $caisse->solde());
        $this->assertSame('Approuvée', $demande->fresh()->statut);

        // La caisse ne rétablit pas ; l'administrateur oui
        $this->actingAs($financier)->post("/tresorerie/operations/{$op->id}/retablir", ['motif' => 'X'])->assertForbidden();
        $this->actingAs($admin)->get('/tresorerie/operations')->assertSee("Rétablir l'écriture", false);
        $this->post("/tresorerie/operations/{$op->id}/retablir", ['motif' => 'Ce n\'était pas un doublon'])->assertSessionHasNoErrors();
        $this->assertEquals(900, $caisse->solde());
        $this->assertFalse($op->fresh()->annulee);
        $this->assertSame(['Payée', $op->id], [$demande->fresh()->statut, $demande->fresh()->operation_id]);
        $this->assertSame(3, Operation::count()); // rien n'est supprimé : paiement, annulation, rétablissement

        // Et on peut encore l'annuler, puis la rétablir à nouveau
        $this->post("/tresorerie/operations/{$op->id}/annuler", ['motif' => 'Finalement si'])->assertSessionHasNoErrors();
        $this->assertEquals(1000, $caisse->solde());
        $this->post("/tresorerie/operations/{$op->id}/retablir", ['motif' => 'Non'])->assertSessionHasNoErrors();
        $this->assertEquals(900, $caisse->solde());
    }

    public function test_facture_demande_et_cloture_se_retablissent(): void
    {
        $admin = $this->compte('admin');
        $financier = $this->compte('financier');
        $direction = $this->compte('direction');
        $client = Tiers::create(['type' => 'client', 'nom' => 'Hôtel']);
        $f = Vente::facturer(['tiers_id' => $client->id, 'devise' => 'USD', 'date' => today()->toDateString(), 'echeance' => today()->addMonth()->toDateString()],
            [['designation' => 'Pose', 'quantite' => 1, 'prix' => 500]]);

        // Facture : seul l'administrateur l'annule, et il la rétablit
        $this->actingAs($financier)->post("/factures/{$f->id}/annuler")->assertForbidden();
        $this->actingAs($admin)->post("/factures/{$f->id}/annuler", ['motif' => 'Émise en double'])->assertRedirect();
        $this->assertTrue($f->fresh()->annulee);
        $this->get("/factures/{$f->id}")->assertSee('Rétablir la facture');
        $this->post("/factures/{$f->id}/retablir")->assertRedirect();
        $this->assertFalse($f->fresh()->annulee);

        // Demande rejetée par erreur : remise en attente par l'administrateur seulement
        $d = Demande::create(['date' => today(), 'demandeur_id' => $financier->id, 'montant' => 900, 'devise' => 'USD', 'motif' => 'Groupe électrogène', 'statut' => 'En attente']);
        $this->actingAs($direction)->post("/demandes/{$d->id}/decision", ['decision' => 'Rejetée', 'motif_rejet' => 'Trop cher'])->assertSessionHasNoErrors();
        $this->post("/demandes/{$d->id}/rouvrir")->assertForbidden();
        $this->actingAs($admin)->post("/demandes/{$d->id}/rouvrir")->assertSessionHasNoErrors();
        $this->assertSame(['En attente', null, null], [$d->fresh()->statut, $d->fresh()->valideur_id, $d->fresh()->motif_rejet]);

        // Clôture de caisse saisie par erreur : annulée puis rétablie
        $caisse = Compte::create(['nom' => 'Caisse', 'type' => 'caisse', 'devise' => 'USD', 'solde_initial' => 100]);
        $c = Cloture::create(['compte_id' => $caisse->id, 'date' => today(), 'theorique' => 100, 'compte_reel' => 90, 'ecart' => -10, 'justification' => 'X']);
        $this->actingAs($financier)->post("/tresorerie/clotures/{$c->id}/annuler", ['motif' => 'Erreur'])->assertForbidden();
        $this->actingAs($admin)->post("/tresorerie/clotures/{$c->id}/annuler", ['motif' => 'Mauvais compte'])->assertSessionHasNoErrors();
        $this->assertTrue($c->fresh()->annulee);
        $this->post("/tresorerie/clotures/{$c->id}/annuler")->assertSessionHasNoErrors();
        $this->assertFalse($c->fresh()->annulee);
    }

    public function test_un_mouvement_de_stock_est_annule_puis_retabli(): void
    {
        $admin = $this->compte('admin');
        $chef = $this->compte('chef_projet');
        $a = Article::create(['nom' => 'Caméra dôme', 'reference' => 'CAM-1', 'categorie' => 'Caméras et enregistreurs', 'unite' => 'pièce']);
        $this->actingAs($admin);
        Stock::mouvement($a, 'entree', ['quantite' => 10, 'prix_unitaire' => 50]);
        $erreur = Stock::mouvement($a, 'entree', ['quantite' => 10, 'prix_unitaire' => 80]); // saisie en trop
        $this->assertEquals([20, 65], [$a->fresh()->quantite, $a->fresh()->cmp]);

        $this->actingAs($chef)->post("/stock/mouvements/{$erreur->id}/annuler", ['motif' => 'X'])->assertForbidden();
        $this->actingAs($admin)->post("/stock/mouvements/{$erreur->id}/annuler", ['motif' => 'Livraison saisie deux fois'])->assertSessionHasNoErrors();
        $this->assertEquals([10, 50], [$a->fresh()->quantite, $a->fresh()->cmp]); // le coût moyen revient
        $this->assertTrue($erreur->fresh()->annule);

        // Annuler la correction rétablit le mouvement d'origine
        $correction = MouvementStock::where('annule_de', $erreur->id)->firstOrFail();
        $this->post("/stock/mouvements/{$correction->id}/annuler", ['motif' => 'Il y avait bien deux livraisons'])->assertSessionHasNoErrors();
        $this->assertEquals(20, $a->fresh()->quantite);
        $this->assertFalse($erreur->fresh()->annule);
        $this->get('/stock/mouvements')->assertOk()->assertSee('Correction');
    }

    public function test_modeles_droits_et_anciennes_valeurs(): void
    {
        $admin = $this->compte('admin');
        $chef = $this->compte('chef_projet');
        $m = Modele::create(['nom' => 'Vidéosurveillance', 'contenu' => ['phases' => [], 'taches' => []]]);
        $this->actingAs($chef)->post("/modeles/{$m->id}/supprimer")->assertForbidden();
        $this->actingAs($admin)->post("/modeles/{$m->id}/supprimer")->assertRedirect();
        $this->assertNull(Modele::find($m->id));
        $this->get('/projets/nouveau')->assertSee('Modèles supprimés');
        $this->post("/modeles/{$m->id}/retablir")->assertRedirect();
        $this->assertNotNull(Modele::find($m->id));

        // Droits : le dernier changement s'annule (et l'annulation aussi)
        $avant = Permissions::droit('commercial', 'stock');
        $this->post('/admin/droits', ['droits' => ['commercial' => ['stock' => ['niveau' => 'lecture']]]])->assertRedirect();
        $this->assertSame('r', Permissions::droit('commercial', 'stock'));
        $this->post('/admin/droits/precedents')->assertRedirect();
        $this->assertSame($avant, Permissions::droit('commercial', 'stock'));
        $this->post('/admin/droits/precedents')->assertRedirect();
        $this->assertSame('r', Permissions::droit('commercial', 'stock'));

        // Toute modification garde l'ancienne valeur dans le journal
        $p = Projet::create(['nom' => 'Chantier A', 'statut' => 'En cours']);
        $p->update(['nom' => 'Chantier Alpha']);
        $this->assertStringContainsString('nom : « Chantier A » → « Chantier Alpha »', Journal::where('entite', 'projets')->latest('id')->value('detail'));
    }

    public function test_compte_administrateur_active_ou_desactive_avec_mot_de_passe(): void
    {
        $admin = $this->compte('admin');
        $autre = $this->compte('admin', '2');
        $ligne = fn (User $u, array $x = []) => $x + ['name' => $u->name, 'role' => $u->role, 'actif' => 1, 'departement_id' => null];
        $this->actingAs($admin);

        // Sans mot de passe, ou avec un mauvais : refusé
        $this->post("/admin/utilisateurs/{$autre->id}", $ligne($autre, ['actif' => 0]))->assertSessionHasErrors('confirmation');
        $this->post("/admin/utilisateurs/{$autre->id}", $ligne($autre, ['actif' => 0, 'confirmation' => 'mauvais']))->assertSessionHasErrors('confirmation');
        $this->assertTrue($autre->fresh()->actif);

        // Avec son mot de passe : désactivé, puis réactivé
        $this->post("/admin/utilisateurs/{$autre->id}", $ligne($autre, ['actif' => 0, 'confirmation' => 'motdepasse1']))->assertSessionHasNoErrors();
        $this->assertFalse($autre->fresh()->actif);
        $this->post("/admin/utilisateurs/{$autre->id}", $ligne($autre, ['confirmation' => 'motdepasse1']))->assertSessionHasNoErrors();
        $this->assertTrue($autre->fresh()->actif);

        // Promouvoir un compte en administrateur ou en créer un : mot de passe aussi
        $tech = $this->compte('technicien');
        $this->post("/admin/utilisateurs/{$tech->id}", $ligne($tech, ['role' => 'admin']))->assertSessionHasErrors('confirmation');
        $this->post('/admin/utilisateurs', ['name' => 'Nouvel admin', 'email' => 'na@test.cd', 'role' => 'admin', 'password' => 'motdepasse12'])->assertSessionHasErrors('confirmation');
        $this->post('/admin/utilisateurs', ['name' => 'Nouvel admin', 'email' => 'na@test.cd', 'role' => 'admin', 'password' => 'motdepasse12', 'confirmation' => 'motdepasse1'])->assertSessionHasNoErrors();

        // Un compte ordinaire se modifie sans mot de passe ; le dernier administrateur actif ne peut pas être désactivé
        $this->post("/admin/utilisateurs/{$tech->id}", $ligne($tech, ['actif' => 0]))->assertSessionHasNoErrors();
        User::whereKeyNot($admin->id)->where('role', 'admin')->update(['actif' => false]);
        $this->post("/admin/utilisateurs/{$admin->id}", $ligne($admin, ['actif' => 0, 'confirmation' => 'motdepasse1']))->assertSessionHasErrors('role');
    }
}
