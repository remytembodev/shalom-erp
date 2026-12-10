<?php

namespace Tests\Feature;

use App\Models\Equipement;
use App\Models\Facture;
use App\Models\Opportunite;
use App\Models\Projet;
use App\Models\Tiers;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route as Routes;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use ReflectionMethod;
use ReflectionNamedType;
use Tests\TestCase;

/**
 * Filet de sécurité global : chaque page (web) et chaque lecture (API) est ouverte avec chaque rôle,
 * sur les données de démonstration. Aucune ne doit planter (erreur 500) ni charger une relation
 * dans une boucle (requête N+1, interdite hors production : voir AppServiceProvider).
 *
 * Les identifiants des adresses ({projet}, {facture}…) sont pris dans la base : le type du paramètre
 * du contrôleur donne le modèle, et l'on prend son premier enregistrement.
 * Un refus (403/404) ou une redirection est normal selon le rôle : seul un plantage fait échouer le test.
 */
class ToutesLesPagesTest extends TestCase
{
    use RefreshDatabase;

    /** Adresses à ne pas ouvrir : effets de bord (déconnexion, déploiement) ou hors de l'application. */
    private const EXCLUES = [
        '#^api/deploiement#', '#^api/planificateur#', '#^deconnexion#', '#^api/deconnexion#', '#^sanctum/#', '#^up$#',
        '#^installation#', '#^_#', '#^storage/#',
    ];

    /** Paramètres d'adresse qui ne sont pas des enregistrements : les valeurs valides de chacun. */
    private const VALEURS_LIBRES = ['liste' => ['tiers', 'fournisseurs', 'articles', 'equipements']];

    /** Pages qui ont besoin d'un paramètre de requête pour s'afficher. */
    private const PARAMETRES = ['devis/nouveau' => '?opportunite=1'];

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake(); // aucun appel sortant (taux de change, conférence, notifications)
        Mail::fake();
        Storage::fake('local');
        // Les limites de fréquence protègent la connexion ; ici, elles masqueraient des pages derrière des 429
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->seed(DemoSeeder::class);
        // Double authentification déjà faite, comme après une vraie connexion : sinon les profils qui l'exigent
        // (administrateur…) seraient renvoyés vers « Ma sécurité » et leurs pages ne seraient jamais affichées
        User::query()->update(['deux_facteurs_actif_le' => now(), 'deux_facteurs_secret' => 'JBSWY3DPEHPK3PXP']);
        $this->completerDonnees();
    }

    /**
     * Les données de démonstration n'ont ni devis, ni maintenance, ni achats, ni réunion… :
     * on les crée par les vrais formulaires de l'application (ce qui vérifie aussi ces créations).
     */
    private function completerDonnees(): void
    {
        $admin = User::where('role', 'admin')->firstOrFail();
        $tech = User::where('role', 'technicien')->firstOrFail();
        $client = Tiers::where('type', '!=', 'fournisseur')->orderBy('id')->firstOrFail();
        $fournisseur = Tiers::where('type', 'fournisseur')->firstOrFail();
        $projet = Projet::firstOrFail();
        $this->actingAs($admin);
        $ok = fn ($r) => $r->assertSessionHasNoErrors()->assertRedirect();

        $ok($this->post('/devis', ['opportunite_id' => Opportunite::value('id'), 'devise' => 'USD', 'lignes' => [['designation' => 'Borne wifi', 'quantite' => 2, 'prix' => '150']]]));
        $facture = Facture::orderBy('id')->firstOrFail();
        $ok($this->post("/factures/{$facture->id}/avoirs", ['montant' => '1', 'motif' => 'Geste commercial', 'date' => today()->toDateString()]));
        $ok($this->post('/maintenance/contrats', ['tiers_id' => $client->id, 'objet' => 'Vidéosurveillance', 'periodicite_mois' => 3, 'montant' => '450',
            'devise' => 'USD', 'date_debut' => today()->toDateString(), 'prochaine_visite' => today()->addDays(5)->toDateString(), 'technicien_id' => $tech->id]));
        $eq = Equipement::create(['tiers_id' => $client->id, 'designation' => 'Caméra dôme', 'numero_serie' => 'SN-A1', 'fin_garantie' => today()->addMonths(6)]);
        $ok($this->post('/interventions', ['tiers_id' => $client->id, 'equipement_id' => $eq->id, 'titre' => 'Plus d\'image', 'priorite' => 'Normale', 'technicien_id' => $tech->id]));
        $ok($this->post('/achats/commandes', ['tiers_id' => $fournisseur->id, 'date' => today()->toDateString(), 'devise' => 'USD',
            'lignes' => [['designation' => 'Câble réseau', 'quantite' => '3', 'prix' => '20']]]));
        $ok($this->post('/reunions', ['maintenant' => 1, 'titre' => 'Point chantier', 'duree' => 30, 'invites' => User::where('id', '!=', $admin->id)->pluck('id')->all()]));
        $ok($this->post("/projets/{$projet->id}/documents", ['fichier' => UploadedFile::fake()->create('plan.pdf', 20, 'application/pdf')]));
        $ok($this->post("/projets/{$projet->id}/actualites", ['texte' => 'Câblage terminé.', 'photos' => [UploadedFile::fake()->image('chantier.jpg')]]));
        $this->app['auth']->forgetGuards();
    }

    public function test_aucune_page_ne_plante_quel_que_soit_le_role(): void
    {
        $plantages = [];
        $vues = 0;
        foreach (array_keys(User::ROLES) as $role) {
            $u = User::where('role', $role)->firstOrFail();
            foreach ($this->routesALire() as $route) {
                foreach ($this->adresses($route) as $adresse) {
                    $api = str_starts_with($route->uri(), 'api/');
                    $this->app['auth']->forgetGuards();
                    if ($api) {
                        Sanctum::actingAs($u);
                    } else {
                        $this->actingAs($u);
                    }
                    try {
                        $reponse = $api ? $this->getJson('/'.$adresse) : $this->get('/'.$adresse);
                        $statut = $reponse->getStatusCode();
                        // Les exports (StreamedResponse) n'ont pas de propriété « exception » : on ne la lit qu'en cas d'erreur
                        $erreur = $statut >= 500 && isset($reponse->baseResponse->exception) ? $reponse->baseResponse->exception->getMessage() : null;
                    } catch (\Throwable $e) {
                        $statut = 500;
                        $erreur = $e->getMessage();
                    }
                    $vues++;
                    if ($statut >= 500) {
                        $plantages[] = "[{$role}] GET /{$adresse} → {$statut} : ".mb_substr((string) $erreur, 0, 300);
                    }
                }
            }
        }

        $this->assertGreaterThan(500, $vues, 'Trop peu de pages ouvertes : la recherche des routes ne fonctionne plus.');
        $this->assertSame([], $plantages, "Pages en erreur :\n".implode("\n", $plantages));
    }

    /** @return list<Route> les routes GET de l'application (hors exclusions). */
    private function routesALire(): array
    {
        return collect(Routes::getRoutes()->getRoutes())
            ->filter(fn (Route $r) => in_array('GET', $r->methods(), true))
            ->filter(fn (Route $r) => is_string($r->getAction('uses')) && str_starts_with($r->getAction('uses'), 'App\\'))
            ->reject(fn (Route $r) => collect(self::EXCLUES)->contains(fn ($motif) => preg_match($motif, $r->uri())))
            ->values()->all();
    }

    /**
     * Les adresses à ouvrir pour une route : ses paramètres remplis avec des enregistrements existants
     * (ou chacune des valeurs libres connues). Aucune si un paramètre ne peut pas être rempli.
     *
     * @return list<string>
     */
    private function adresses(Route $route): array
    {
        [$classe, $methode] = explode('@', $route->getAction('uses'));
        $types = [];
        foreach ((new ReflectionMethod($classe, $methode))->getParameters() as $p) {
            $t = $p->getType();
            if ($t instanceof ReflectionNamedType && is_subclass_of($t->getName(), Model::class)) {
                $types[$p->getName()] = $t->getName();
            }
        }
        $adresses = [$route->uri().(self::PARAMETRES[$route->uri()] ?? '')];
        foreach ($route->parameterNames() as $nom) {
            $modele = $types[$nom] ?? null;
            if (isset(self::VALEURS_LIBRES[$nom])) {
                $valeurs = self::VALEURS_LIBRES[$nom];
            } elseif ($modele !== null) {
                $cle = (new $modele)->getRouteKeyName();
                $valeurs = array_filter([$modele::query()->orderBy($cle)->value($cle)], fn ($v) => $v !== null);
            } else {
                $valeurs = []; // paramètre libre (jeton, nom de fichier…) : sans valeur sûre, on ne devine pas
            }
            $adresses = collect($adresses)->flatMap(fn ($a) => array_map(fn ($v) => preg_replace('#\{'.$nom.'\??\}#', (string) $v, $a), $valeurs))->all();
        }

        return $adresses;
    }
}
