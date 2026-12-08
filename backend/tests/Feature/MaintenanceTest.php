<?php

namespace Tests\Feature;

use App\Mail\MessageErp;
use App\Models\ContratMaintenance;
use App\Models\Equipement;
use App\Models\Intervention;
use App\Models\Tiers;
use App\Models\User;
use App\Support\Maintenance;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Module Maintenance et SAV : contrats et visites préventives, parc, dépannages, bon signé, facturation, droits. */
class MaintenanceTest extends TestCase
{
    use RefreshDatabase;

    /** Une signature dessinée (un trait en zigzag). */
    private const SIGNATURE = [[[0.1, 0.5], [0.2, 0.3], [0.3, 0.7], [0.4, 0.3], [0.5, 0.6]]];

    private function compte(string $role, string $n = ''): User
    {
        $u = User::create(['name' => ucfirst($role)." $n", 'email' => "$role$n@test.cd", 'password' => 'motdepasse1', 'role' => $role]);
        $u->forceFill(['deux_facteurs_secret' => encrypt('JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP'), 'deux_facteurs_actif_le' => now()])->save();

        return $u;
    }

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake();
        Mail::fake();
    }

    public function test_contrat_visites_preventives_automatiques_et_prochaine_visite(): void
    {
        $chef = $this->compte('chef_projet');
        $tech = $this->compte('technicien');
        $client = Tiers::create(['type' => 'client', 'nom' => 'Hôtel Bel Horizon', 'email' => 'contact@hotel.cd']);

        $this->actingAs($chef)->post('/maintenance/contrats', ['tiers_id' => $client->id, 'objet' => 'Vidéosurveillance, 16 caméras', 'periodicite_mois' => 3,
            'montant' => '450', 'devise' => 'USD', 'date_debut' => today()->toDateString(), 'prochaine_visite' => today()->addDays(5)->toDateString(),
            'technicien_id' => $tech->id, 'delai_intervention_heures' => 24])->assertRedirect();
        $c = ContratMaintenance::firstOrFail();
        $this->assertMatchesRegularExpression('/^CM-\d{4}-0001$/', $c->reference);
        $this->get("/maintenance/contrats/{$c->id}")->assertOk()->assertSee('Vidéosurveillance');

        // Tâche du matin : la visite de la semaine est créée une seule fois, et le technicien prévenu
        $this->artisan('erp:visites')->assertSuccessful();
        $this->artisan('erp:visites')->assertSuccessful();
        $visite = Intervention::where('type', 'preventive')->sole();
        $this->assertSame([$tech->id, 'Planifiée', true], [$visite->technicien_id, $visite->statut, $visite->couverte]);
        Mail::assertSent(MessageErp::class, fn ($m) => $m->hasTo($tech->email) && str_contains($m->sujet, 'Nouvelle intervention'));

        // Le technicien la voit, la démarre, la termine : la prochaine visite avance d'un trimestre
        $this->actingAs($tech)->get('/maintenance')->assertOk()->assertSee($visite->numero);
        $this->post("/interventions/{$visite->id}/demarrer")->assertRedirect();
        $this->post("/interventions/{$visite->id}/terminer", ['rapport' => ''])->assertSessionHasErrors('rapport');
        $this->post("/interventions/{$visite->id}/terminer", ['rapport' => 'Nettoyage des optiques, réglage de 2 caméras.'])->assertSessionHasNoErrors();
        $this->assertSame(today()->addDays(5)->addMonthsNoOverflow(3)->toDateString(), $c->fresh()->prochaine_visite->toDateString());
    }

    public function test_depannage_couverture_signature_bon_et_facturation(): void
    {
        $secretaire = $this->compte('secretariat');
        $tech = $this->compte('technicien');
        $financier = $this->compte('financier');
        $client = Tiers::create(['type' => 'client', 'nom' => 'Clinique Ngaliema', 'email' => 'admin@clinique.cd']);
        $couverte = Equipement::create(['tiers_id' => $client->id, 'designation' => 'Caméra dôme', 'numero_serie' => 'SN-A1', 'fin_garantie' => today()->addMonths(6)]);
        $horsGarantie = Equipement::create(['tiers_id' => $client->id, 'designation' => 'Enregistreur 16 voies', 'numero_serie' => 'SN-B2', 'fin_garantie' => today()->subDay()]);

        // Le secrétariat enregistre deux pannes : l'une sous garantie, l'autre facturable
        $this->actingAs($secretaire)->post('/interventions', ['tiers_id' => $client->id, 'equipement_id' => $couverte->id, 'titre' => 'Plus d\'image',
            'priorite' => 'Urgente', 'technicien_id' => $tech->id, 'date_prevue' => now()->addHour()->format('Y-m-d H:i')])->assertRedirect();
        $this->post('/interventions', ['tiers_id' => $client->id, 'equipement_id' => $horsGarantie->id, 'titre' => 'Disque plein', 'priorite' => 'Normale',
            'technicien_id' => $tech->id])->assertRedirect();
        [$garantie, $facturable] = Intervention::orderBy('id')->get();
        $this->assertTrue($garantie->couverte);
        $this->assertFalse($facturable->couverte);
        $this->assertSame('En panne', $couverte->fresh()->statut);
        // Un équipement d'un autre client est refusé
        $autre = Tiers::create(['type' => 'client', 'nom' => 'Autre']);
        $this->post('/interventions', ['tiers_id' => $autre->id, 'equipement_id' => $couverte->id, 'titre' => 'X', 'priorite' => 'Normale'])->assertSessionHasErrors('equipement_id');

        // Sur place : rapport et signature du client en une fois ; le bon part par e-mail
        $this->actingAs($tech)->post("/interventions/{$facturable->id}/demarrer");
        $this->post("/interventions/{$facturable->id}/signer", ['signataire' => 'Dr Mbuyi', 'traits' => json_encode([[[0.5, 0.5]]]), 'rapport' => 'x'])->assertSessionHasErrors('signature');
        $this->post("/interventions/{$facturable->id}/signer", ['signataire' => 'Dr Mbuyi', 'traits' => json_encode(self::SIGNATURE),
            'rapport' => 'Disque remplacé (2 To), enregistrements restaurés.', 'etat_equipement' => 'En service', 'envoyer' => 1])->assertSessionHasNoErrors();
        $facturable->refresh();
        $this->assertSame(['Terminée', 'Dr Mbuyi'], [$facturable->statut, $facturable->signataire]);
        Storage::assertExists($facturable->signature);
        $this->assertSame("\x89PNG", substr(Storage::get($facturable->signature), 0, 4)); // image redessinée par le serveur
        Mail::assertSent(MessageErp::class, fn ($m) => $m->hasTo('admin@clinique.cd') && $m->pdf && str_starts_with($m->pdf, '%PDF'));
        $this->get("/interventions/{$facturable->id}/bon")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get("/interventions/{$facturable->id}/signature")->assertOk();
        $this->post("/interventions/{$facturable->id}/signer", ['signataire' => 'Autre', 'traits' => json_encode(self::SIGNATURE)])->assertStatus(422);

        // Facturation : seulement l'intervention facturable, une seule fois
        $this->actingAs($financier)->get("/factures/nouvelle?intervention={$garantie->id}")->assertStatus(422);
        $this->get("/factures/nouvelle?intervention={$facturable->id}")->assertOk()->assertSee($facturable->numero);
        $this->post('/factures', ['tiers_id' => $client->id, 'devise' => 'USD', 'date' => today()->toDateString(), 'echeance' => today()->addMonth()->toDateString(),
            'intervention_id' => $facturable->id, 'lignes' => [['designation' => 'Remplacement disque', 'quantite' => 1, 'prix' => '180']]])->assertRedirect();
        $this->assertFalse($facturable->fresh()->facturable());
        $this->get("/factures/nouvelle?intervention={$facturable->id}")->assertStatus(422);
    }

    public function test_droits_technicien_commercial_et_profils_sans_acces(): void
    {
        $tech = $this->compte('technicien');
        $autreTech = $this->compte('technicien', '2');
        $commercial = $this->compte('commercial');
        $sien = Tiers::create(['type' => 'client', 'nom' => 'Client du commercial', 'commercial_id' => $commercial->id]);
        $autre = Tiers::create(['type' => 'client', 'nom' => 'Autre client']);
        $confiee = Maintenance::creer(['tiers_id' => $autre->id, 'titre' => 'Alarme', 'technicien_id' => $tech->id], null);
        $deSonClient = Maintenance::creer(['tiers_id' => $sien->id, 'titre' => 'Badge', 'technicien_id' => $autreTech->id], null);

        // Le technicien : uniquement ses interventions, ni contrats ni parc, ni création
        $this->actingAs($tech)->get("/interventions/{$confiee->id}")->assertOk();
        $this->get("/interventions/{$deSonClient->id}")->assertForbidden();
        $this->get('/maintenance/contrats')->assertForbidden();
        $this->post('/interventions', ['tiers_id' => $autre->id, 'titre' => 'X', 'priorite' => 'Normale'])->assertForbidden();
        $this->post("/interventions/{$deSonClient->id}/demarrer")->assertForbidden();

        // Le commercial : lecture des interventions de ses clients seulement
        $this->actingAs($commercial)->get("/interventions/{$deSonClient->id}")->assertOk();
        $this->get("/interventions/{$confiee->id}")->assertForbidden();
        $this->post("/interventions/{$deSonClient->id}/demarrer")->assertForbidden();
        $this->post('/maintenance/contrats', ['tiers_id' => $sien->id, 'objet' => 'X', 'periodicite_mois' => 1, 'devise' => 'USD', 'date_debut' => today()->toDateString()])->assertForbidden();
    }

    public function test_parcours_du_technicien_sur_l_application_mobile(): void
    {
        $tech = User::create(['name' => 'Tech', 'email' => 'tech@test.cd', 'password' => 'motdepasse1', 'role' => 'technicien']);
        $client = Tiers::create(['type' => 'client', 'nom' => 'Banque Matadi', 'email' => 'dg@banque.cd', 'telephone' => '+243810000000']);
        $e = Equipement::create(['tiers_id' => $client->id, 'designation' => 'Centrale alarme', 'numero_serie' => 'AL-9']);
        $i = Maintenance::creer(['tiers_id' => $client->id, 'equipement_id' => $e->id, 'titre' => 'Sirène muette', 'technicien_id' => $tech->id], null);

        // Le profil ouvre l'onglet « Interventions »
        $this->postJson('/api/connexion', ['email' => 'tech@test.cd', 'password' => 'motdepasse1'])->assertOk()->assertJsonPath('utilisateur.interventions', true);
        Sanctum::actingAs($tech);
        $this->getJson('/api/interventions')->assertOk()->assertJsonPath('0.numero', $i->numero)->assertJsonPath('0.client', 'Banque Matadi');
        $this->getJson("/api/interventions/{$i->id}")->assertOk()->assertJsonPath('saisissable', true)->assertJsonPath('client_detail.telephone', '+243810000000')
            ->assertJsonPath('equipement_detail.numero_serie', 'AL-9');

        $this->postJson("/api/interventions/{$i->id}/demarrer")->assertOk();
        $this->post("/api/interventions/{$i->id}/photos", ['justificatif' => UploadedFile::fake()->image('sirene.jpg')], ['Accept' => 'application/json'])->assertCreated();
        $this->getJson("/api/interventions/{$i->id}")->assertJsonPath('signable', true)->assertJsonCount(1, 'photos');
        // Signature : traits envoyés tels quels, rapport et fin dans le même envoi
        $this->postJson("/api/interventions/{$i->id}/signature", ['signataire' => 'M. Kabasele', 'traits' => self::SIGNATURE,
            'rapport' => 'Sirène remplacée, test complet de la centrale.', 'etat_equipement' => 'En service', 'envoyer' => true])
            ->assertOk()->assertJsonPath('envoye', true);
        $this->assertSame(['Terminée', 'M. Kabasele', 'En service'], [$i->fresh()->statut, $i->fresh()->signataire, $e->fresh()->statut]);
        Mail::assertSent(MessageErp::class, fn ($m) => $m->hasTo('dg@banque.cd'));

        // Une intervention d'un autre technicien reste invisible
        $autre = Maintenance::creer(['tiers_id' => $client->id, 'titre' => 'Autre'], null);
        $this->getJson("/api/interventions/{$autre->id}")->assertForbidden();
        $this->postJson("/api/interventions/{$autre->id}/demarrer")->assertForbidden();
    }

    public function test_annulation_visite_reporte_le_contrat_et_depannage_remet_l_equipement(): void
    {
        $chef = $this->compte('chef_projet');
        $client = Tiers::create(['type' => 'client', 'nom' => 'Banque du Fleuve']);
        $c = ContratMaintenance::create(['reference' => 'CM-T-1', 'tiers_id' => $client->id, 'objet' => 'Contrôle d\'accès', 'periodicite_mois' => 3,
            'montant' => 0, 'devise' => 'USD', 'date_debut' => today()->subMonth(), 'prochaine_visite' => today()->addDays(3)]);
        Maintenance::genererVisites();
        $visite = Intervention::where('type', 'preventive')->sole();

        // Annuler la visite reporte la suivante : la planification du matin ne la recrée pas
        $this->actingAs($chef)->post("/interventions/{$visite->id}", ['titre' => $visite->titre, 'priorite' => 'Normale', 'annuler' => 1])->assertRedirect();
        $this->assertSame('Annulée', $visite->fresh()->statut);
        $this->assertSame(today()->addDays(3)->addMonthsNoOverflow(3)->toDateString(), $c->fresh()->prochaine_visite->toDateString());
        $this->assertSame(0, Maintenance::genererVisites());

        // Une panne annulée remet l'équipement en service
        $e = Equipement::create(['tiers_id' => $client->id, 'designation' => 'Lecteur de badge']);
        $panne = Maintenance::creer(['tiers_id' => $client->id, 'equipement_id' => $e->id, 'type' => 'depannage', 'titre' => 'Ne lit plus les badges'], $chef);
        $this->assertSame('En panne', $e->fresh()->statut);
        $this->post("/interventions/{$panne->id}", ['titre' => $panne->titre, 'priorite' => 'Normale', 'annuler' => 1])->assertRedirect();
        $this->assertSame('En service', $e->fresh()->statut);
    }

    public function test_delai_promis_echeance_renouvellement_et_periodes_facturees(): void
    {
        $this->travelTo(today()->setTime(9, 0)); // le « +5 h » ci-dessous ne doit pas franchir minuit
        $direction = $this->compte('direction');
        $client = Tiers::create(['type' => 'client', 'nom' => 'Port de Matadi']);
        $c = ContratMaintenance::create(['reference' => 'CM-T-2', 'tiers_id' => $client->id, 'objet' => 'Réseau', 'periodicite_mois' => 3,
            'montant' => 300, 'devise' => 'USD', 'date_debut' => today()->subMonths(4), 'date_fin' => today()->addDays(10),
            'delai_intervention_heures' => 4, 'statut' => 'Actif']);

        // Délai promis : 4 h après l'enregistrement de la panne
        $panne = Maintenance::creer(['tiers_id' => $client->id, 'type' => 'depannage', 'titre' => 'Coupure réseau'], $direction);
        $this->assertSame($c->id, $panne->contrat_id);
        $this->assertFalse($panne->delaiDepasse());
        $this->travel(5)->hours();
        $this->assertTrue($panne->fresh()->delaiDepasse());
        $this->actingAs($direction)->get('/')->assertOk()->assertSee('Délai promis dépassé')->assertSee('Contrats à renouveler');

        // Deux trimestres commencés, rien de facturé : la facture propose le premier
        $this->assertSame(2, $c->periodesAFacturer());
        // Qui facture (le financier) part de la prochaine période
        $this->actingAs($this->compte('financier'))->get("/factures/nouvelle?contrat={$c->id}")->assertOk()->assertSee(today()->subMonths(4)->toDateString());
        $facture = fn (string $debut, string $fin) => $this->post('/factures', ['tiers_id' => $client->id, 'devise' => 'USD', 'date' => today()->toDateString(),
            'echeance' => today()->addMonth()->toDateString(), 'contrat_id' => $c->id, 'periode_debut' => $debut, 'periode_fin' => $fin,
            'lignes' => [['designation' => 'Trimestre', 'quantite' => 1, 'prix' => 300]]]);
        [$d1, $f1] = $c->prochainePeriode();
        $facture($d1->toDateString(), $f1->toDateString())->assertSessionHasNoErrors();
        $this->assertSame(1, $c->fresh()->periodesAFacturer());
        // La même période ne se facture pas deux fois
        $facture($d1->toDateString(), $f1->toDateString())->assertSessionHasErrors('periode_debut');
        $this->assertSame($f1->copy()->addDay()->toDateString(), $c->fresh()->prochainePeriode()[0]->toDateString());

        // Échéance dans moins de 30 jours : renouvellement pour la durée d'origine (4 mois ici)
        $this->assertTrue($c->fresh()->finProche());
        $ancienneFin = $c->fresh()->date_fin;
        $this->assertSame(4, $c->fresh()->dureeMois());
        $this->actingAs($direction)->post("/maintenance/contrats/{$c->id}/renouveler")->assertRedirect();
        $this->assertSame($ancienneFin->copy()->addMonthsNoOverflow(4)->toDateString(), $c->fresh()->date_fin->toDateString());
        $this->assertFalse($c->fresh()->finProche());

        // Le récapitulatif quotidien signale le délai dépassé et la période restant à facturer
        $this->artisan('erp:rappels --apercu')->expectsOutputToContain('Délai de dépannage promis dépassé')
            ->expectsOutputToContain('Contrats de maintenance à facturer')->assertSuccessful();
    }
}
