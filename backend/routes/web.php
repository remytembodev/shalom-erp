<?php

use App\Http\Controllers\AchatController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\Api\MessagerieApiController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\AvisController;
use App\Http\Controllers\ComptesClientsController;
use App\Http\Controllers\ConfidentialiteController;
use App\Http\Controllers\CorrectionController;
use App\Http\Controllers\CourrierController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DemandeController;
use App\Http\Controllers\DevisController;
use App\Http\Controllers\EspaceClientController;
use App\Http\Controllers\FactureController;
use App\Http\Controllers\FichierController;
use App\Http\Controllers\InterventionController;
use App\Http\Controllers\ListeController;
use App\Http\Controllers\MessagerieController;
use App\Http\Controllers\OpportuniteController;
use App\Http\Controllers\ParcController;
use App\Http\Controllers\PdfController;
use App\Http\Controllers\PlanningController;
use App\Http\Controllers\ProjetController;
use App\Http\Controllers\ProspectController;
use App\Http\Controllers\ProspectionController;
use App\Http\Controllers\PushController;
use App\Http\Controllers\RapprochementController;
use App\Http\Controllers\RechercheController;
use App\Http\Controllers\ReunionController;
use App\Http\Controllers\SecuriteController;
use App\Http\Controllers\StockController;
use App\Http\Controllers\TacheController;
use App\Http\Controllers\TresorerieController;
use Illuminate\Support\Facades\Route;

Route::get('/installation', [AuthController::class, 'installation']);
Route::post('/installation', [AuthController::class, 'installer']);
Route::get('/connexion', [AuthController::class, 'formulaire'])->name('login');
Route::post('/connexion', [AuthController::class, 'connecter'])->middleware('throttle:10,1');
Route::get('/connexion/code', [AuthController::class, 'formulaireCode']);
Route::post('/connexion/code', [AuthController::class, 'verifierCode'])->middleware('throttle:10,1');

// Politique de confidentialité : lisible sans être connecté
Route::get('/confidentialite', [ConfidentialiteController::class, 'voir']);

// Pièce jointe de la messagerie ouverte depuis le téléphone : lien signé et limité dans le temps
Route::get('/messagerie/fichier-signe/{message}', [MessagerieApiController::class, 'fichierSigne'])->middleware('signed')->name('messagerie.fichier');

// Liens d'application : le lien d'invitation reçu par e-mail ouvre directement l'application (Android / iOS)
Route::get('/.well-known/assetlinks.json', [EspaceClientController::class, 'assetlinks']);
Route::get('/.well-known/apple-app-site-association', [EspaceClientController::class, 'associationApple']);

// --- Espace client : les clients suivent leurs projets dans l'application mobile uniquement.
// Restent sur le web : l'activation du compte et le mot de passe oublié (liens reçus par e-mail),
// et les fichiers ouverts depuis l'application (liens signés, limités dans le temps).
Route::prefix('espace-client')->group(function () {
    Route::get('/', [EspaceClientController::class, 'application']);
    Route::get('/invitation/{jeton}', [EspaceClientController::class, 'invitation'])->where('jeton', '[A-Za-z0-9]{48}');
    Route::post('/invitation/{jeton}', [EspaceClientController::class, 'activer'])->where('jeton', '[A-Za-z0-9]{48}')->middleware('throttle:10,1');
    Route::post('/invitation/{jeton}/renvoyer', [EspaceClientController::class, 'renvoyer'])->where('jeton', '[A-Za-z0-9]{48}')->middleware('throttle:10,1');
    Route::match(['get', 'post'], '/mot-de-passe-oublie', [EspaceClientController::class, 'oublie'])->middleware('throttle:10,1');
    Route::get('/s/{type}/{id}/{compte}', [EspaceClientController::class, 'fichierSigne'])->whereNumber('id')->middleware('signed')->name('client.fichier');
    // Anciennes adresses (connexion, pages de projet) : la page qui renvoie vers l'application
    Route::get('/{reste}', fn () => redirect('/espace-client'))->where('reste', '.*');
});

Route::middleware(['auth', 'inactivite', 'compte_actif', 'confidentialite', 'deux_facteurs'])->group(function () {
    // Le navigateur signale une activité locale (formulaire en cours de saisie) : repousse la déconnexion automatique
    Route::get('/activite', fn () => response()->noContent());
    Route::get('/confidentialite/accepter', [ConfidentialiteController::class, 'formulaire']);
    Route::post('/confidentialite/accepter', [ConfidentialiteController::class, 'accepter']);
    Route::post('/deconnexion', [AuthController::class, 'deconnecter']);
    Route::get('/securite', [SecuriteController::class, 'index']);
    Route::post('/securite/activer', [SecuriteController::class, 'activer']);
    Route::post('/securite/codes', [SecuriteController::class, 'regenererCodes']);
    Route::post('/securite/desactiver', [SecuriteController::class, 'desactiver']);
    Route::post('/securite/mot-de-passe', [SecuriteController::class, 'motDePasse']);
    Route::post('/securite/notifications', [SecuriteController::class, 'notifications']);
    // Notifications push de ce navigateur
    Route::post('/notifications/push/abonner', [PushController::class, 'abonner'])->middleware('throttle:20,1');
    Route::post('/notifications/push/desabonner', [PushController::class, 'desabonner']);
    Route::post('/notifications/push/essai', [PushController::class, 'essai'])->middleware('throttle:5,1');
    Route::post('/securite/whatsapp-test', [SecuriteController::class, 'testWhatsApp'])->middleware('throttle:5,1');
    Route::get('/', DashboardController::class);
    Route::get('/recherche', RechercheController::class);
    Route::get('/calendrier', [PlanningController::class, 'calendrier']);

    // --- Salle de réunion en ligne (audio + partage d'écran) : tout utilisateur de l'équipe ---
    Route::get('/reunions', [ReunionController::class, 'index']);
    Route::post('/reunions', [ReunionController::class, 'store'])->middleware('throttle:20,1');
    Route::get('/reunions/{reunion}', [ReunionController::class, 'show'])->whereNumber('reunion');
    Route::post('/reunions/{reunion}', [ReunionController::class, 'update'])->whereNumber('reunion');
    Route::post('/reunions/{reunion}/annuler', [ReunionController::class, 'annuler']);
    Route::post('/reunions/{reunion}/terminer', [ReunionController::class, 'terminer']);
    Route::get('/reunions/{reunion}/salle', [ReunionController::class, 'salle']);
    Route::post('/reunions/{reunion}/jeton', [ReunionController::class, 'jeton'])->middleware('throttle:30,1');
    Route::post('/reunions/{reunion}/moderer', [ReunionController::class, 'moderer'])->middleware('throttle:60,1');

    // --- Messagerie interne : tout utilisateur connecté (les règles fines sont dans App\Support\Messagerie) ---
    Route::get('/messagerie', [MessagerieController::class, 'index']);
    Route::get('/messagerie/fiches', [MessagerieController::class, 'fiches'])->middleware('throttle:60,1');
    Route::post('/messagerie/prive', [MessagerieController::class, 'prive']);
    Route::post('/messagerie/groupes', [MessagerieController::class, 'creerGroupe']);
    Route::post('/messagerie/groupes/{conversation}', [MessagerieController::class, 'modifierGroupe']);
    Route::post('/messagerie/messages/{message}/supprimer', [MessagerieController::class, 'supprimer']);
    Route::post('/messagerie/messages/{message}/reagir', [MessagerieController::class, 'reagir'])->middleware('throttle:60,1');
    Route::post('/messagerie/sondages/{sondage}/voter', [MessagerieController::class, 'voter'])->middleware('throttle:30,1');
    Route::post('/messagerie/sondages/{sondage}/clore', [MessagerieController::class, 'clore']);
    Route::get('/messagerie/messages/{message}/fichier', [MessagerieController::class, 'fichier']);
    Route::get('/messagerie/{conversation}', [MessagerieController::class, 'show']);
    Route::get('/avis/{avis}', [AvisController::class, 'ouvrir'])->whereNumber('avis');
    Route::post('/avis/tout-lu', [AvisController::class, 'toutLu']);
    Route::post('/notifications/vues', [AvisController::class, 'vues']);
    Route::get('/messagerie/{conversation}/etat', [MessagerieController::class, 'etat']);
    Route::post('/messagerie/{conversation}/messages', [MessagerieController::class, 'envoyer'])->middleware('throttle:30,1');

    // --- Espace client, côté équipe : comptes des clients, actualités, documents visibles, échanges ---
    Route::post('/prospects/{tiers}/comptes-clients', [ComptesClientsController::class, 'inviter'])->middleware('throttle:20,1');
    Route::post('/comptes-clients/{compte}/inviter', [ComptesClientsController::class, 'renvoyer'])->middleware('throttle:10,1');
    Route::post('/comptes-clients/{compte}/activer', [ComptesClientsController::class, 'basculer']);
    Route::post('/projets/{projet}/visible-client', [ComptesClientsController::class, 'visibleProjet']);
    Route::post('/projets/{projet}/actualites', [ComptesClientsController::class, 'publier'])->middleware('throttle:20,1');
    Route::post('/projets/{projet}/echanges', [ComptesClientsController::class, 'echanges']);
    Route::post('/actualites/{actualite}/supprimer', [ComptesClientsController::class, 'retirer']);
    Route::get('/actualites/photos/{photo}', [ComptesClientsController::class, 'photo']);
    Route::post('/documents/{document}/visible-client', [ComptesClientsController::class, 'documentVisible']);

    // --- Prospects ---
    // Rapports commerciaux : droit distinct (déclaré avant /prospects/{tiers})
    Route::get('/prospects/rapports', [ProspectController::class, 'rapports'])->middleware('droit:rapports_commerciaux');
    Route::middleware('droit:prospects')->group(function () {
        Route::get('/prospects', [ProspectController::class, 'index']);
        Route::get('/prospects/export', [ProspectController::class, 'export']);
        Route::get('/pipeline', [OpportuniteController::class, 'pipeline']);
        // Programme de prospection : chacun le sien, la direction celui de ses commerciaux
        Route::get('/prospection', [ProspectionController::class, 'index']);
        Route::middleware('droit:prospects,w')->group(function () {
            Route::get('/prospects/nouveau', [ProspectController::class, 'create']);
            Route::post('/prospects', [ProspectController::class, 'store']);
            Route::post('/prospects/import', [ProspectController::class, 'import']);
            Route::post('/prospects/{tiers}', [ProspectController::class, 'update']);
            Route::post('/prospects/{tiers}/interactions', [ProspectController::class, 'interaction']);
            Route::post('/interactions/{interaction}', [ProspectController::class, 'modifierInteraction']);
            Route::post('/prospects/{tiers}/relances', [ProspectController::class, 'relance']);
            Route::post('/prospects/{tiers}/documents', [ProspectController::class, 'document']);
            Route::post('/relances/{relance}/fait', [ProspectController::class, 'relanceFaite']);
            Route::post('/prospection/objectifs', [ProspectionController::class, 'objectifs']);
            Route::post('/prospection/actions', [ProspectionController::class, 'store']);
            Route::post('/prospection/actions/{action}', [ProspectionController::class, 'update']);
            Route::post('/prospection/actions/{action}/faite', [ProspectionController::class, 'faite']);
            Route::post('/prospection/actions/{action}/annuler', [ProspectionController::class, 'annuler']);
            Route::post('/prospection/actions/{action}/rouvrir', [ProspectionController::class, 'rouvrir']);
            Route::post('/opportunites', [OpportuniteController::class, 'store']);
            Route::post('/opportunites/{opportunite}', [OpportuniteController::class, 'update']);
            Route::post('/opportunites/{opportunite}/etape', [OpportuniteController::class, 'etape']);
            Route::get('/devis/nouveau', [DevisController::class, 'create']);
            Route::post('/devis', [DevisController::class, 'store']);
            Route::post('/devis/{devis}/statut', [DevisController::class, 'statut']);
            Route::post('/devis/{devis}/validite', [DevisController::class, 'validite']);
            Route::post('/devis/{devis}/envoyer', [PdfController::class, 'envoyerDevis']);
        });
        Route::get('/prospects/{tiers}', [ProspectController::class, 'show']);
        Route::get('/opportunites/{opportunite}', [OpportuniteController::class, 'show']);
        Route::get('/devis/{devis}', [DevisController::class, 'show']);
        Route::get('/devis/{devis}/pdf', [PdfController::class, 'devis']);
    });

    // --- Trésorerie ---
    Route::middleware('droit:tresorerie')->group(function () {
        Route::get('/tresorerie', [TresorerieController::class, 'index']);
        Route::get('/tresorerie/operations', [TresorerieController::class, 'operations']);
        Route::get('/tresorerie/clotures', [TresorerieController::class, 'clotures']);
        Route::get('/tresorerie/echeancier', [TresorerieController::class, 'echeancier']);
        Route::get('/tresorerie/previsionnel', [TresorerieController::class, 'previsionnel']);
        Route::get('/tresorerie/rapports', [TresorerieController::class, 'rapports']);
        Route::get('/tresorerie/prevu-realise', [TresorerieController::class, 'prevuRealise']);
        Route::get('/tresorerie/rapprochement', [RapprochementController::class, 'index']);
        Route::get('/factures', [FactureController::class, 'index']);
        Route::get('/justificatifs/{operation}', [FichierController::class, 'justificatif']);
        Route::get('/recus/{operation}', [FactureController::class, 'recu']);
        Route::get('/recus/{operation}/pdf', [PdfController::class, 'recu']);
        Route::middleware('droit:tresorerie,w')->group(function () {
            Route::post('/tresorerie/operations', [TresorerieController::class, 'storeOperation']);
            // Corrections après coup : administrateur seulement (les autres profils lui signalent l'erreur)
            Route::post('/tresorerie/operations/{operation}/annuler', [TresorerieController::class, 'annuler'])->middleware('droit:admin');
            Route::post('/tresorerie/operations/{operation}/projet', [TresorerieController::class, 'imputer'])->middleware('droit:admin');
            Route::post('/tresorerie/transferts', [TresorerieController::class, 'transfert']);
            Route::post('/tresorerie/taux', [TresorerieController::class, 'taux']);
            Route::post('/tresorerie/comptes', [TresorerieController::class, 'compte']);
            Route::post('/tresorerie/clotures', [TresorerieController::class, 'cloturer']);
            Route::post('/tresorerie/dettes', [TresorerieController::class, 'dette']);
            Route::post('/tresorerie/dettes/{dette}/payer', [TresorerieController::class, 'payerDette']);
            Route::post('/tresorerie/prevu-realise', [TresorerieController::class, 'enregistrerPrevisions']);
            Route::post('/tresorerie/rapprochement/import', [RapprochementController::class, 'importer']);
            Route::post('/tresorerie/rapprochement/pointer', [RapprochementController::class, 'pointer']);
            Route::post('/tresorerie/rapprochement/depointer/{operation}', [RapprochementController::class, 'depointer']);
            Route::post('/tresorerie/rapprochement/lignes/{ligne}/retirer', [RapprochementController::class, 'supprimerLigne']);
            Route::post('/tresorerie/charges', [TresorerieController::class, 'charge']);
            Route::post('/tresorerie/charges/{charge}/retirer', [TresorerieController::class, 'retirerCharge']);
            Route::get('/factures/nouvelle', [FactureController::class, 'create']);
            Route::post('/factures', [FactureController::class, 'store']);
            Route::post('/factures/{facture}/paiements', [FactureController::class, 'paiement']);
            Route::post('/factures/{facture}/annuler', [FactureController::class, 'annuler'])->middleware('droit:admin');
            Route::post('/factures/{facture}/avoirs', [FactureController::class, 'avoir']);
            Route::post('/factures/{facture}/remboursements', [FactureController::class, 'rembourser']);
            Route::post('/avoirs/{avoir}/annuler', [FactureController::class, 'annulerAvoir'])->middleware('droit:admin');
            Route::post('/factures/{facture}/envoyer', [PdfController::class, 'envoyerFacture']);
            Route::post('/demandes/{demande}/payer', [DemandeController::class, 'payer']);
        });
        Route::get('/factures/{facture}', [FactureController::class, 'show']);
        Route::get('/factures/{facture}/pdf', [PdfController::class, 'facture']);
        Route::get('/avoirs/{avoir}/pdf', [PdfController::class, 'avoir']);
    });

    // --- Demandes de dépense ---
    Route::middleware('droit:demandes')->group(function () {
        Route::get('/demandes', [DemandeController::class, 'index']);
        Route::post('/demandes', [DemandeController::class, 'store']);
        Route::get('/demandes/{demande}/justificatif', [DemandeController::class, 'justificatif']);
        Route::post('/demandes/{demande}/decision', [DemandeController::class, 'decision'])->middleware('droit:valider');
    });

    // --- Projets ---
    Route::middleware('droit:projets')->group(function () {
        Route::get('/projets', [ProjetController::class, 'index']);
        Route::get('/projets/charge', [PlanningController::class, 'charge'])->middleware('droit:charge');
        Route::get('/projets/nouveau', [ProjetController::class, 'create'])->middleware('droit:projets,w');
        Route::post('/projets', [ProjetController::class, 'store'])->middleware('droit:projets,w');
        Route::get('/projets/{projet}', [ProjetController::class, 'show']);
        Route::get('/projets/{projet}/kanban', [ProjetController::class, 'kanban']);
        Route::get('/projets/{projet}/gantt', [PlanningController::class, 'gantt']);
        Route::get('/projets/{projet}/rapport', [ProjetController::class, 'rapport']);
        Route::get('/projets/{projet}/rapport/pdf', [PdfController::class, 'rapport']);
        Route::post('/projets/{projet}', [ProjetController::class, 'update']);
        Route::post('/projets/{projet}/phases', [ProjetController::class, 'phase']);
        Route::post('/phases/{phase}', [ProjetController::class, 'modifierPhase']);
        Route::post('/phases/{phase}/supprimer', [ProjetController::class, 'supprimerPhase'])->middleware('droit:admin');
        Route::post('/projets/{projet}/taches', [ProjetController::class, 'tache']);
        Route::post('/projets/{projet}/jalons', [ProjetController::class, 'jalon']);
        Route::post('/projets/{projet}/budgets', [ProjetController::class, 'budget']);
        Route::post('/projets/{projet}/documents', [ProjetController::class, 'document']);
        Route::post('/taches/{tache}/details', [TacheController::class, 'update']);
        Route::post('/projets/{projet}/modele', [ProjetController::class, 'enregistrerModele']);
        Route::post('/modeles/{modele}/supprimer', [ProjetController::class, 'supprimerModele'])->middleware('droit:admin');
        Route::post('/jalons/{jalon}/atteint', [ProjetController::class, 'jalonAtteint']);
    });
    // --- Maintenance et SAV ---
    // Interventions : accessibles au technicien à qui elles sont confiées, même sans le module (contrôle dans le contrôleur)
    Route::get('/maintenance', [InterventionController::class, 'index']);
    Route::post('/interventions', [InterventionController::class, 'store']);
    Route::get('/interventions/{intervention}', [InterventionController::class, 'show']);
    Route::post('/interventions/{intervention}', [InterventionController::class, 'update']);
    Route::post('/interventions/{intervention}/demarrer', [InterventionController::class, 'demarrer']);
    Route::post('/interventions/{intervention}/terminer', [InterventionController::class, 'terminer']);
    Route::post('/interventions/{intervention}/signer', [InterventionController::class, 'signer'])->middleware('throttle:20,1');
    Route::post('/interventions/{intervention}/photos', [InterventionController::class, 'photo'])->middleware('throttle:30,1');
    Route::get('/interventions/{intervention}/bon', [InterventionController::class, 'bon']);
    Route::get('/interventions/{intervention}/signature', [InterventionController::class, 'signature']);
    Route::post('/interventions/{intervention}/envoyer', [InterventionController::class, 'envoyer'])->middleware('throttle:10,1');
    Route::middleware('droit:maintenance')->group(function () {
        Route::get('/maintenance/contrats', [ParcController::class, 'contrats']);
        Route::get('/maintenance/contrats/{contrat}', [ParcController::class, 'contrat']);
        Route::get('/maintenance/equipements', [ParcController::class, 'equipements']);
        Route::get('/maintenance/equipements/{equipement}', [ParcController::class, 'equipement']);
        Route::middleware('droit:maintenance,w')->group(function () {
            Route::post('/maintenance/contrats', [ParcController::class, 'creerContrat']);
            Route::post('/maintenance/contrats/{contrat}', [ParcController::class, 'modifierContrat']);
            Route::post('/maintenance/contrats/{contrat}/equipements', [ParcController::class, 'couvrir']);
            Route::post('/maintenance/contrats/{contrat}/visite', [ParcController::class, 'planifierVisite']);
            Route::post('/maintenance/contrats/{contrat}/renouveler', [ParcController::class, 'renouveler']);
            Route::post('/maintenance/equipements', [ParcController::class, 'creerEquipement']);
            Route::post('/maintenance/equipements/{equipement}', [ParcController::class, 'modifierEquipement']);
        });
    });
    // Tâches : accessibles à leur responsable même sans le module Projets (contrôle dans le contrôleur)
    Route::get('/mes-taches', [TacheController::class, 'mesTaches']);
    // Achats et fournisseurs (droit « achats » : la direction seulement par défaut)
    Route::middleware('droit:achats')->group(function () {
        Route::get('/achats', [AchatController::class, 'index']);
        Route::get('/achats/factures', [AchatController::class, 'factures']);
        Route::get('/achats/fournisseurs', [AchatController::class, 'fournisseurs']);
        Route::middleware('droit:achats,w')->group(function () {
            Route::get('/achats/commandes/nouvelle', [AchatController::class, 'nouvelle']);
            Route::post('/achats/commandes', [AchatController::class, 'store']);
            Route::get('/achats/commandes/{commande}/modifier', [AchatController::class, 'modifier']);
            Route::post('/achats/commandes/{commande}', [AchatController::class, 'update']);
            Route::post('/achats/commandes/{commande}/statut', [AchatController::class, 'statut']);
            Route::post('/achats/commandes/{commande}/receptions', [AchatController::class, 'receptionner']);
            Route::get('/achats/factures/nouvelle', [AchatController::class, 'nouvelleFacture']);
            Route::post('/achats/factures', [AchatController::class, 'storeFacture']);
            Route::post('/achats/factures/{facture}/annuler', [AchatController::class, 'annulerFacture']);
            Route::post('/achats/fournisseurs', [AchatController::class, 'creerFournisseur']);
            Route::post('/achats/fournisseurs/{fournisseur}', [AchatController::class, 'modifierFournisseur']);
        });
        Route::get('/achats/commandes/{commande}', [AchatController::class, 'show']);
        Route::get('/achats/commandes/{commande}/pdf', [AchatController::class, 'pdf']);
        Route::get('/achats/fournisseurs/{fournisseur}', [AchatController::class, 'fournisseur']);
    });

    Route::get('/listes/{liste}', [ListeController::class, 'chercher'])->middleware('throttle:120,1');
    Route::post('/taches/{tache}', [ProjetController::class, 'majTache']);
    Route::get('/taches/{tache}', [TacheController::class, 'show']);
    Route::post('/taches/{tache}/commentaires', [TacheController::class, 'commenter']);
    Route::post('/taches/{tache}/temps', [TacheController::class, 'temps']);
    Route::post('/taches/{tache}/photos', [TacheController::class, 'photo'])->middleware('throttle:30,1');
    Route::get('/documents/{document}', [FichierController::class, 'document']);

    // --- Courrier (les droits fins par courrier sont vérifiés dans le contrôleur) ---
    Route::middleware('droit:courrier')->group(function () {
        Route::get('/courriers', [CourrierController::class, 'index']);
        Route::post('/courriers', [CourrierController::class, 'store'])->middleware('droit:courrier,w');
        Route::get('/courriers/{courrier}', [CourrierController::class, 'show']);
        Route::post('/courriers/{courrier}', [CourrierController::class, 'update']);
        Route::post('/courriers/{courrier}/modifier', [CourrierController::class, 'modifier'])->middleware('droit:courrier,w');
        Route::post('/courriers/{courrier}/annoter', [CourrierController::class, 'annoter']);
        Route::get('/courriers/{courrier}/fichier', [CourrierController::class, 'fichier']);
        Route::post('/courriers/{courrier}/fichier', [CourrierController::class, 'joindre']);
        Route::post('/courriers/{courrier}/accuse', [CourrierController::class, 'accuse']);
        Route::get('/courriers/{courrier}/accuse', [CourrierController::class, 'decharge']);
    });

    // --- Stock ---
    Route::middleware('droit:stock')->group(function () {
        Route::get('/stock', [StockController::class, 'index']);
        Route::get('/stock/mouvements', [StockController::class, 'mouvements']);
        Route::get('/stock/{article}', [StockController::class, 'show']);
        Route::middleware('droit:stock,w')->group(function () {
            Route::post('/stock', [StockController::class, 'store']);
            Route::post('/stock/mouvements', [StockController::class, 'mouvement']);
            Route::post('/stock/{article}', [StockController::class, 'update']);
            Route::post('/stock/{article}/mouvements', [StockController::class, 'mouvement']);
        });
    });

    // --- Administration ---
    // --- Retours en arrière : pour l'administrateur, aucune action n'est définitive ---
    Route::middleware('droit:admin')->group(function () {
        Route::post('/tresorerie/operations/{operation}/retablir', [CorrectionController::class, 'retablirOperation']);
        Route::post('/factures/{facture}/retablir', [CorrectionController::class, 'retablirFacture']);
        Route::post('/demandes/{demande}/rouvrir', [CorrectionController::class, 'rouvrirDemande']);
        Route::post('/stock/mouvements/{mouvement}/annuler', [CorrectionController::class, 'annulerMouvement']);
        Route::post('/tresorerie/clotures/{cloture}/annuler', [CorrectionController::class, 'basculerCloture']);
        Route::post('/phases/{id}/retablir', [CorrectionController::class, 'retablirPhase'])->whereNumber('id');
        Route::post('/modeles/{id}/retablir', [CorrectionController::class, 'retablirModele'])->whereNumber('id');
        Route::post('/admin/droits/precedents', [CorrectionController::class, 'droitsPrecedents']);
    });

    Route::middleware('droit:admin')->prefix('admin')->group(function () {
        Route::get('/', [AdminController::class, 'index']);
        Route::post('/utilisateurs', [AdminController::class, 'utilisateur']);
        Route::post('/utilisateurs/{user}', [AdminController::class, 'majUtilisateur']);
        Route::post('/utilisateurs/{user}/reinitialiser-2fa', [AdminController::class, 'reinitialiserDeuxFacteurs']);
        Route::post('/email-test', [AdminController::class, 'emailTest']);
        Route::post('/parametres', [AdminController::class, 'parametres']);
        Route::post('/services', [AdminController::class, 'service']);
        Route::post('/categories', [AdminController::class, 'categorie']);
        Route::post('/departements', [AdminController::class, 'departement']);
        Route::post('/departements/{departement}', [AdminController::class, 'majDepartement']);
        Route::get('/journal', [AdminController::class, 'journal']);
        Route::get('/droits', [AdminController::class, 'droits']);
        Route::post('/droits', [AdminController::class, 'enregistrerDroits']);
        Route::post('/droits/reinitialiser', [AdminController::class, 'reinitialiserDroits']);
        Route::match(['get', 'post'], '/sauvegardes', [AdminController::class, 'sauvegardes']);
        Route::get('/sauvegardes/{nom}', [AdminController::class, 'telechargerSauvegarde']);
    });
});
