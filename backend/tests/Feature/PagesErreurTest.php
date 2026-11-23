<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** Pages d'erreur à la charte : neutres, sans détail technique ni information sur les fonctionnalités. */
class PagesErreurTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.debug' => false]);
        Route::middleware('web')->get('/_essai/{code}', fn (string $code) => match ($code) {
            'modele' => User::findOrFail(999999),
            'metier' => abort(422, 'Cette demande est déjà traitée.'),
            'panne' => throw new \RuntimeException('SQLSTATE secret /var/www/erp/.env'),
            default => abort((int) $code),
        });
    }

    public function test_page_introuvable_a_la_charte_sans_detail_technique(): void
    {
        $r = $this->get('/cette-page-n-existe-pas')->assertNotFound();
        $r->assertSee('Page introuvable')->assertSee('/css/erreurs.css', false)->assertSee('EKENGE')->assertSee('Que faire ?');
        // Un élément absent ne trahit ni le modèle ni la table
        $this->get('/_essai/modele')->assertNotFound()->assertDontSee('App\\Models')->assertDontSee('No query results');
    }

    public function test_aucune_information_sur_l_application(): void
    {
        // Le message métier n'est jamais repris, ni aucune mention des modules
        $r = $this->get('/_essai/metier')->assertStatus(422)->assertSee('La demande n’a pas abouti')->assertDontSee('Cette demande est déjà traitée.');
        foreach (['tableau de bord', 'facture', 'courrier', 'client', 'Ctrl K', 'Mo', 'minutes', 'téléphone', 'mot de passe'] as $mot) {
            $r->assertDontSee($mot);
        }
        $this->get('/_essai/403')->assertForbidden()->assertSee('Accès refusé');
        $this->get('/_essai/419')->assertStatus(419)->assertSee('Page expirée');
        $this->get('/_essai/429')->assertStatus(429)->assertSee('Trop de demandes');
        $this->get('/_essai/413')->assertStatus(413)->assertSee('Envoi trop volumineux')->assertDontSee('Mo');
    }

    public function test_erreur_serveur_avec_reference_et_maintenance_qui_se_recharge(): void
    {
        $r = $this->get('/_essai/panne')->assertStatus(500);
        $r->assertSee('Une erreur est survenue')->assertSee('Référence :')->assertDontSee('SQLSTATE')->assertDontSee('.env');
        $this->get('/_essai/503')->assertStatus(503)->assertSee('Service indisponible')->assertSee('http-equiv="refresh" content="60"', false);
        $this->get('/_essai/502')->assertStatus(502)->assertSee('Service indisponible');
    }
}
