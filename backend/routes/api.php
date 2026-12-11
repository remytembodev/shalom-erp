<?php

use App\Http\Controllers\Api\AchatApiController as Ac;
use App\Http\Controllers\Api\BureauApiController as Bu;
use App\Http\Controllers\Api\CourrierApiController as Co;
use App\Http\Controllers\Api\DemandeApiController;
use App\Http\Controllers\Api\EspaceClientApiController;
use App\Http\Controllers\Api\InterventionApiController;
use App\Http\Controllers\Api\MessagerieApiController;
use App\Http\Controllers\Api\OutilsApiController;
use App\Http\Controllers\Api\ProjetApiController;
use App\Http\Controllers\Api\ProspectApiController;
use App\Http\Controllers\Api\ProspectionApiController;
use App\Http\Controllers\Api\ReunionApiController;
use App\Http\Controllers\Api\SessionApiController;
use App\Http\Controllers\Api\StockApiController as St;
use App\Http\Controllers\AvisController;
use App\Http\Controllers\BiometrieController;
use App\Http\Controllers\ConfidentialiteController;
use App\Http\Controllers\DeploiementController;
use App\Http\Controllers\FichierController;
use App\Http\Controllers\PushController;
use App\Http\Controllers\SanteController;
use Illuminate\Support\Facades\Route;

Route::post('/connexion', [SessionApiController::class, 'connexion'])->middleware('throttle:10,1');
Route::post('/connexion/empreinte', [BiometrieController::class, 'connexion'])->middleware('throttle:10,1');

// Surveillance de disponibilité (sans session ni connexion). Pas de limiteur : ses compteurs sont en base
// et l'adresse doit répondre proprement même quand la base est en panne.
Route::get('/sante', SanteController::class);

// Hébergement mutualisé sans terminal : mise à jour de la base et tâches planifiées déclenchées par une adresse protégée
Route::match(['get', 'post'], '/deploiement', [DeploiementController::class, 'installer'])->middleware('throttle:10,1');
Route::match(['get', 'post'], '/planificateur', [DeploiementController::class, 'planificateur']);

// Lien d'invitation d'un client ouvert dans l'application : état, choix du mot de passe, nouveau lien si expiré
Route::prefix('client/invitation/{jeton}')->where(['jeton' => '[A-Za-z0-9]{48}'])->group(function () {
    Route::get('/', [EspaceClientApiController::class, 'invitation'])->middleware('throttle:20,1');
    Route::post('/', [EspaceClientApiController::class, 'activer'])->middleware('throttle:10,1');
    Route::post('/renvoyer', [EspaceClientApiController::class, 'renvoyer'])->middleware('throttle:10,1');
});

// Limite par utilisateur : large pour la synchronisation des saisies hors ligne, bloque les abus
// Espace client (application mobile) : jeton d'un compte client, jamais les routes du personnel
Route::middleware(['auth:sanctum', 'espace_client', 'throttle:120,1'])->prefix('client')->group(function () {
    Route::get('/moi', [EspaceClientApiController::class, 'moi']);
    Route::get('/projets', [EspaceClientApiController::class, 'projets']);
    Route::get('/projets/{projet}', [EspaceClientApiController::class, 'projet']);
    Route::get('/projets/{projet}/actualites', [EspaceClientApiController::class, 'actualites']);
    Route::get('/projets/{projet}/echanges', [EspaceClientApiController::class, 'echanges']);
    Route::post('/projets/{projet}/echanges', [EspaceClientApiController::class, 'ecrire'])->middleware('throttle:30,1');
    Route::post('/mot-de-passe', [EspaceClientApiController::class, 'motDePasse'])->middleware('throttle:6,1');
    Route::post('/notifications', [EspaceClientApiController::class, 'preferences']);
    Route::post('/notifications/appareil', [PushController::class, 'appareilMobile'])->middleware('throttle:20,1');
    Route::post('/notifications/appareil/retirer', [PushController::class, 'retirerMobile']);
    Route::post('/deconnexion', [EspaceClientApiController::class, 'deconnexion']);
});

Route::middleware(['auth:sanctum', 'personnel', 'compte_actif', 'confidentialite', 'throttle:300,1', 'idempotence'])->group(function () {
    Route::get('/confidentialite', [ConfidentialiteController::class, 'texte']);
    Route::post('/confidentialite/accepter', [ConfidentialiteController::class, 'accepterApi']);
    Route::post('/deconnexion', [SessionApiController::class, 'deconnexion']);
    Route::get('/moi', [SessionApiController::class, 'moi']);
    Route::post('/mot-de-passe', [SessionApiController::class, 'motDePasse'])->middleware('throttle:6,1,mot-de-passe');
    // Connexion par empreinte digitale : activer ou désactiver sur ce téléphone
    Route::post('/biometrie/activer', [BiometrieController::class, 'activer'])->middleware('throttle:10,1');
    Route::post('/biometrie/desactiver', [BiometrieController::class, 'desactiver']);
    // Notifications push : jeton Expo du téléphone
    Route::post('/notifications/appareil', [PushController::class, 'appareilMobile'])->middleware('throttle:20,1');
    Route::post('/notifications/appareil/retirer', [PushController::class, 'retirerMobile']);
    Route::post('/notifications/essai', [PushController::class, 'essai'])->middleware('throttle:5,1');
    Route::get('/tableau-de-bord', [SessionApiController::class, 'tableauDeBord']);
    Route::get('/reference', [SessionApiController::class, 'reference']);
    Route::get('/calendrier', [OutilsApiController::class, 'calendrier']);
    Route::get('/recherche', [OutilsApiController::class, 'recherche']);
    Route::get('/notifications', [Bu::class, 'notifications']);
    Route::post('/notifications/vues', [Bu::class, 'notificationsVues']);
    Route::get('/compteurs', [Bu::class, 'compteurs']);
    Route::post('/avis/tout-lu', [AvisController::class, 'toutLu']);
    Route::post('/avis/{avis}/lu', [AvisController::class, 'lu']);

    // Salle de réunion en ligne
    Route::get('/reunions', [ReunionApiController::class, 'index']);
    Route::post('/reunions', [ReunionApiController::class, 'store'])->middleware('throttle:20,1');
    Route::get('/reunions/{reunion}', [ReunionApiController::class, 'show'])->whereNumber('reunion');
    Route::post('/reunions/{reunion}', [ReunionApiController::class, 'update'])->whereNumber('reunion');
    Route::post('/reunions/{reunion}/annuler', [ReunionApiController::class, 'annuler']);
    Route::post('/reunions/{reunion}/terminer', [ReunionApiController::class, 'terminer']);
    Route::post('/reunions/{reunion}/jeton', [ReunionApiController::class, 'jeton'])->middleware('throttle:30,1');
    Route::post('/reunions/{reunion}/moderer', [ReunionApiController::class, 'moderer'])->middleware('throttle:60,1');

    // Messagerie interne : tout utilisateur connecté (règles dans App\Support\Messagerie)
    Route::get('/messagerie', [MessagerieApiController::class, 'index']);
    Route::get('/messagerie/contacts', [MessagerieApiController::class, 'contacts']);
    Route::get('/messagerie/fiches', [MessagerieApiController::class, 'fiches'])->middleware('throttle:60,1');
    Route::post('/messagerie/prive', [MessagerieApiController::class, 'prive']);
    Route::post('/messagerie/messages/{message}/supprimer', [MessagerieApiController::class, 'supprimer']);
    Route::post('/messagerie/messages/{message}/reagir', [MessagerieApiController::class, 'reagir'])->middleware('throttle:60,1');
    Route::post('/messagerie/sondages/{sondage}/voter', [MessagerieApiController::class, 'voter'])->middleware('throttle:30,1');
    Route::post('/messagerie/sondages/{sondage}/clore', [MessagerieApiController::class, 'clore']);
    Route::get('/messagerie/messages/{message}/fichier', [MessagerieApiController::class, 'fichier']);
    Route::get('/messagerie/{conversation}', [MessagerieApiController::class, 'show']);
    Route::post('/messagerie/{conversation}/messages', [MessagerieApiController::class, 'envoyer'])->middleware('throttle:30,1');

    Route::middleware('droit:prospects')->group(function () {
        Route::get('/prospects', [ProspectApiController::class, 'prospects']);
        Route::get('/prospects/{tiers}', [ProspectApiController::class, 'prospect']);
        Route::get('/pipeline', [Bu::class, 'pipeline']);
        Route::get('/opportunites/{opportunite}', [Bu::class, 'opportunite_']);
        Route::get('/prospection', [ProspectionApiController::class, 'semaine']);
        Route::middleware('droit:prospects,w')->group(function () {
            Route::post('/prospects', [ProspectApiController::class, 'creerProspect']);
            Route::post('/prospects/{tiers}/interactions', [ProspectApiController::class, 'interaction']);
            Route::post('/interactions/{interaction}', [ProspectApiController::class, 'modifierInteraction']);
            Route::post('/prospects/{tiers}/relances', [ProspectApiController::class, 'relance']);
            Route::post('/relances/{relance}/fait', [ProspectApiController::class, 'relanceFaite']);
            Route::post('/prospects/{tiers}', [Bu::class, 'modifierProspect']);
            Route::post('/opportunites/{opportunite}/etape', [Bu::class, 'etape']);
            Route::post('/prospection/actions', [ProspectionApiController::class, 'ajouter']);
            Route::post('/prospection/actions/{action}/faite', [ProspectionApiController::class, 'faite']);
            Route::post('/prospection/actions/{action}/reporter', [ProspectionApiController::class, 'reporter']);
            Route::post('/prospection/actions/{action}/annuler', [ProspectionApiController::class, 'annuler']);
        });
    });

    Route::middleware('droit:demandes')->group(function () {
        Route::get('/demandes', [DemandeApiController::class, 'demandes']);
        Route::post('/demandes', [DemandeApiController::class, 'creerDemande']);
        Route::post('/demandes/{demande}/decision', [DemandeApiController::class, 'deciderDemande'])->middleware('droit:valider');
    });

    Route::middleware('droit:projets')->group(function () {
        Route::get('/projets', [ProjetApiController::class, 'projets']);
        Route::get('/projets/{projet}', [ProjetApiController::class, 'projet']);
        Route::post('/projets/{projet}/taches', [ProjetApiController::class, 'creerTache']);
        Route::get('/charge', [OutilsApiController::class, 'charge']);
    });

    // Tâches : accessibles à leur responsable même sans le module Projets (contrôle dans le contrôleur)
    Route::get('/mes-taches', [ProjetApiController::class, 'mesTaches']);
    Route::post('/taches/{tache}', [ProjetApiController::class, 'majTache']);
    Route::get('/taches/{tache}', [ProjetApiController::class, 'tache']);
    Route::post('/taches/{tache}/commentaires', [ProjetApiController::class, 'commenterTache']);
    Route::post('/taches/{tache}/temps', [ProjetApiController::class, 'tempsTache']);
    Route::post('/taches/{tache}/photos', [ProjetApiController::class, 'photoTache'])->middleware('throttle:30,1');
    // Interventions de maintenance (le technicien les voit même sans le module ; contrôle dans le contrôleur)
    Route::get('/interventions', [InterventionApiController::class, 'index']);
    Route::get('/interventions/{intervention}', [InterventionApiController::class, 'show']);
    Route::post('/interventions/{intervention}/demarrer', [InterventionApiController::class, 'demarrer']);
    Route::post('/interventions/{intervention}/terminer', [InterventionApiController::class, 'terminer']);
    Route::post('/interventions/{intervention}/signature', [InterventionApiController::class, 'signature'])->middleware('throttle:20,1');
    Route::post('/interventions/{intervention}/photos', [InterventionApiController::class, 'photo'])->middleware('throttle:30,1');
    Route::get('/documents/{document}', [FichierController::class, 'document']);

    Route::middleware('droit:courrier')->group(function () {
        Route::get('/courriers', [Co::class, 'index']);
        Route::post('/courriers', [Co::class, 'store'])->middleware('droit:courrier,w');
        Route::get('/courriers/{courrier}', [Co::class, 'show']);
        Route::get('/courriers/{courrier}/copie', [Co::class, 'copie']);
        Route::post('/courriers/{courrier}/suivi', [Co::class, 'suivre']);
        Route::post('/courriers/{courrier}/annoter', [Co::class, 'annoter']);
        Route::post('/courriers/{courrier}/accuse', [Co::class, 'accuse']);
        Route::get('/courriers/{courrier}/decharge', [Co::class, 'decharge']);
        Route::post('/courriers/{courrier}/modifier', [Co::class, 'modifier'])->middleware('droit:courrier,w');
    });

    Route::middleware('droit:stock')->group(function () {
        Route::get('/stock', [St::class, 'index']);
        Route::get('/stock/{article}', [St::class, 'show']);
        Route::post('/stock/{article}/mouvements', [St::class, 'mouvement'])->middleware('droit:stock,w');
    });

    // Achats et fournisseurs (la direction seulement par défaut)
    Route::middleware('droit:achats')->group(function () {
        Route::get('/achats', [Ac::class, 'index']);
        Route::get('/achats/factures', [Ac::class, 'factures']);
        Route::get('/achats/fournisseurs', [Ac::class, 'fournisseurs']);
        Route::get('/achats/commandes/{commande}', [Ac::class, 'show']);
        Route::middleware('droit:achats,w')->group(function () {
            Route::get('/achats/reference', [Ac::class, 'reference']);
            Route::post('/achats/commandes', [Ac::class, 'store']);
            Route::post('/achats/commandes/{commande}/statut', [Ac::class, 'statut']);
            Route::post('/achats/commandes/{commande}/receptions', [Ac::class, 'receptionner']);
            Route::post('/achats/factures', [Ac::class, 'storeFacture']);
        });
    });

    Route::middleware('droit:tresorerie')->group(function () {
        Route::get('/factures', [Bu::class, 'factures']);
        Route::get('/factures/{facture}', [Bu::class, 'facture_']);
        Route::middleware('droit:tresorerie,w')->group(function () {
            Route::get('/comptes', [Bu::class, 'comptes']);
            Route::post('/factures/{facture}/paiements', [Bu::class, 'paiement']);
            Route::post('/demandes/{demande}/payer', [Bu::class, 'decaisser']);
        });
    });
});
