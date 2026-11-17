<?php

namespace Tests\Feature;

use App\Models\Relance;
use App\Models\Tiers;
use App\Models\User;
use Database\Seeders\ReferenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Protection contre les doublons : une saisie renvoyée avec la même clé d'unicité n'est enregistrée qu'une fois. */
class IdempotenceTest extends TestCase
{
    use RefreshDatabase;

    private Tiers $client;

    protected function setUp(): void
    {
        parent::setUp();
        ReferenceSeeder::semer();
        $u = User::create(['name' => 'Commercial', 'email' => 'com@test.cd', 'password' => 'motdepasse1', 'role' => 'commercial']);
        $this->client = Tiers::create(['type' => 'client', 'nom' => 'Hôtel Fleuve', 'commercial_id' => $u->id]);
        Sanctum::actingAs($u);
    }

    private function relancer(?string $cle, string $libelle = 'Rappeler le client')
    {
        return $this->postJson("/api/prospects/{$this->client->id}/relances", ['libelle' => $libelle, 'echeance' => today()->addDay()->toDateString()],
            $cle ? ['Idempotency-Key' => $cle] : []);
    }

    public function test_un_renvoi_avec_la_meme_cle_n_enregistre_rien_de_plus(): void
    {
        // Premier envoi : enregistré (le téléphone n'a pas reçu la réponse, il renvoie)
        $premier = $this->relancer('0193f8a2-7c1e-7d5e-9a4b-123456789abc')->assertSuccessful();
        $renvoi = $this->relancer('0193f8a2-7c1e-7d5e-9a4b-123456789abc')->assertSuccessful();
        $this->assertSame(1, Relance::count());
        $this->assertSame($premier->getContent(), $renvoi->getContent());
        $this->assertSame('true', $renvoi->headers->get('Idempotent-Replayed'));

        // Une autre saisie (autre clé) est bien enregistrée ; sans clé, rien ne change
        $this->relancer('0193f8a2-0000-7d5e-9a4b-000000000002')->assertSuccessful();
        $this->relancer(null)->assertSuccessful();
        $this->assertSame(3, Relance::count());
    }

    public function test_une_saisie_refusee_peut_etre_corrigee_et_renvoyee(): void
    {
        $this->relancer('cle-saisie-refusee-01', '')->assertStatus(422);
        $this->relancer('cle-saisie-refusee-01', 'Rappeler')->assertSuccessful();
        $this->assertSame(1, Relance::count());
    }

    public function test_cle_reservee_par_un_envoi_en_cours_ou_reutilisee_ailleurs(): void
    {
        $id = auth()->id();
        // Envoi simultané : la clé est réservée mais pas encore traitée
        DB::table('requetes_traitees')->insert(['user_id' => $id, 'cle' => 'cle-en-cours-0001', 'chemin' => 'POST api/x', 'created_at' => now()]);
        $this->relancer('cle-en-cours-0001')->assertStatus(422); // même clé pour une autre adresse
        DB::table('requetes_traitees')->where('cle', 'cle-en-cours-0001')->update(['chemin' => "POST api/prospects/{$this->client->id}/relances"]);
        $this->relancer('cle-en-cours-0001')->assertStatus(409);
        $this->assertSame(0, Relance::count());
        // Clé mal formée
        $this->relancer('court')->assertStatus(422);
        // Les clés sont propres à chaque utilisateur
        $autre = User::create(['name' => 'Autre', 'email' => 'autre@test.cd', 'password' => 'motdepasse1', 'role' => 'commercial']);
        $this->relancer('cle-partagee-000001')->assertSuccessful();
        $this->client->update(['commercial_id' => $autre->id]);
        Sanctum::actingAs($autre);
        $this->relancer('cle-partagee-000001')->assertSuccessful()->assertHeaderMissing('Idempotent-Replayed');
        $this->assertSame(2, Relance::count());
    }
}
