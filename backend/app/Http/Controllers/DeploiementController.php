<?php

namespace App\Http\Controllers;

use App\Models\Avis;
use App\Support\Erp;
use App\Support\Sauvegarde;
use Database\Seeders\ReferenceSeeder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Remplace le terminal sur un hébergement mutualisé : ces deux adresses lancent la mise à jour de la base
 * et les tâches planifiées. Elles exigent le jeton DEPLOY_TOKEN et répondent 404 s'il est absent ou faux.
 */
class DeploiementController extends Controller
{
    /**
     * Contrôle le jeton DEPLOY_TOKEN ; répond 404 s'il manque ou est faux.
     * Le paramètre d'adresse « ?jeton= » n'est accepté que pour le planificateur (appelé par l'hébergeur) :
     * dans une adresse, le jeton reste dans l'historique du navigateur et dans les journaux du serveur.
     */
    private function verifier(Request $r, bool $adresseAcceptee = false): void
    {
        $attendu = (string) config('app.deploy_token');
        $recu = (string) ($r->header('X-Deploy-Token') ?: $r->post('jeton') ?: ($adresseAcceptee ? $r->query('jeton') : ''));
        abort_unless(strlen($attendu) >= 20 && hash_equals($attendu, $recu), 404);
    }

    /**
     * Mise à jour sur hébergement mutualisé : dossiers, clé de chiffrement, migrations, données de référence.
     * GET /api/deploiement : formulaire où l'on tape la phrase secrète (elle n'apparaît jamais dans l'adresse).
     * POST /api/deploiement : avec l'en-tête X-Deploy-Token (GitHub Actions) ou le champ « jeton » du formulaire.
     */
    public function installer(Request $r)
    {
        if ($r->isMethod('get')) {
            return response()->view('deploiement', ['ancienneAdresse' => $r->has('jeton')])
                ->header('Cache-Control', 'no-store')->header('Referrer-Policy', 'no-referrer');
        }
        $this->verifier($r);
        foreach (['app/private', 'framework/cache/data', 'framework/sessions', 'framework/views', 'logs'] as $dossier) {
            File::ensureDirectoryExists(storage_path($dossier));
        }
        // La clé de chiffrement est créée une seule fois et ne quitte jamais le serveur
        $cle = storage_path('app/.cle');
        $nouvelleCle = false;
        if (! config('app.key') && ! is_file($cle)) {
            File::put($cle, 'base64:'.base64_encode(random_bytes(32)));
            @chmod($cle, 0600);
            $nouvelleCle = true;
        }
        Artisan::call('migrate', ['--force' => true]);
        $migrations = trim(Artisan::output());
        ReferenceSeeder::semer();
        foreach (['config:clear', 'route:clear', 'view:clear'] as $commande) {
            Artisan::call($commande);
        }

        $resultat = ['ok' => true, 'cle_creee' => $nouvelleCle, 'migrations' => preg_split('/\R/', $migrations), 'php' => PHP_VERSION, 'base' => config('database.default')];

        // Depuis le formulaire : une page lisible ; depuis GitHub Actions : la réponse JSON habituelle
        return $r->expectsJson() || $r->hasHeader('X-Deploy-Token')
            ? $resultat
            : response()->view('deploiement', ['resultat' => $resultat])->header('Cache-Control', 'no-store');
    }

    /**
     * Tâches planifiées appelées par l'hébergeur : récapitulatif quotidien et nettoyage des jetons expirés.
     * GET|POST /api/planificateur
     */
    public function planificateur(Request $r)
    {
        $this->verifier($r, adresseAcceptee: true);
        // L'hébergeur appelle cette adresse à intervalle régulier (une fois par heure suffit) :
        // le récapitulatif part au premier appel après 7 h, une seule fois par jour.
        $fait = [];
        if (now()->hour >= 7 && Erp::param('rappels_envoyes_le') !== today()->toDateString()) {
            Erp::definir('rappels_envoyes_le', today()->toDateString());
            // Visites préventives de la semaine d'abord : elles figurent ainsi dans le récapitulatif du technicien
            Artisan::call('erp:visites');
            Artisan::call('erp:rappels');
            // Programme de prospection du jour et du lendemain, sur le téléphone de chaque commercial
            Artisan::call('erp:prospection');
            // Équivalent de « sanctum:prune-expired --hours=24 » : la commande n'existe pas lors d'un appel web
            // (Sanctum ne l'enregistre qu'en ligne de commande), ce qui faisait échouer l'appel en erreur 500
            PersonalAccessToken::where('expires_at', '<', now()->subHours(24))->delete();
            if ($expiration = config('sanctum.expiration')) {
                PersonalAccessToken::where('created_at', '<', now()->subMinutes($expiration + 24 * 60))->delete();
            }
            DB::table('requetes_traitees')->where('created_at', '<', now()->subDays(7))->delete();
            Avis::where('created_at', '<', now()->subDays(Avis::CONSERVATION_JOURS))->delete();
            $fait[] = 'récapitulatif quotidien';
        }

        // Rappel de l'après-midi (relances et actions de prospection du jour pas encore faites), une fois après 14 h
        if (now()->hour >= 14 && Erp::param('rappel_apres_midi_le') !== today()->toDateString()) {
            Erp::definir('rappel_apres_midi_le', today()->toDateString());
            Artisan::call('erp:rappel-apres-midi');
            $fait[] = 'rappel de l\'après-midi';
        }

        // Sauvegardes la nuit (entre 1 h et 6 h) : base chaque jour, complète chaque semaine
        if (now()->hour >= 1 && now()->hour < 6) {
            foreach (['complete' => 7, 'base' => 1] as $type => $jours) {
                if (Sauvegarde::aFaire($type, $jours)) {
                    Sauvegarde::creer($type === 'complete');
                    $fait[] = "sauvegarde $type";
                    break; // une seule par appel, pour rester sous la limite de temps de l'hébergeur
                }
            }
        }

        return ['ok' => true, 'fait' => $fait];
    }
}
