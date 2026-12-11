# Architecture du serveur — carte du code

Ce document aide un nouveau développeur à **trouver où se trouve quoi** dans `backend/` (Laravel 13, PHP 8.3).
Il complète, sans les répéter :
- `README.md` : installer et lancer le projet, comptes de démonstration ;
- `CONTRIBUTING.md` : conventions, règles de sécurité, gestes courants (ajouter un module, un profil, un écran mobile) ;
- `DEPLOIEMENT.md` : mise en ligne sur LWS.

Chaque classe porte un commentaire d'en-tête qui explique son rôle : lire ce commentaire est le moyen le plus rapide de
comprendre un fichier.

## 1. Le trajet d'une requête

```
Navigateur ──► routes/web.php ──► middleware (session, droits) ──► Http/Controllers/XxxController ──┐
                                                                                                   ├─► Support/* (règles métier)
Téléphone  ──► routes/api.php ──► middleware (Sanctum, droits) ──► Http/Controllers/Api/XxxApiController ─┘       │
                                                                                                                  ▼
                                                                                         Models/* (Eloquent, visibilité)
```

- Le **contrôleur web** renvoie une vue Blade (`resources/views`), le **contrôleur API** renvoie du JSON.
- Une règle métier n'est écrite **qu'une fois** : soit dans une classe de `app/Support`, soit dans une méthode statique
  publique d'un contrôleur web (ex. `CourrierController::enregistrer`, `DemandeController::decaisser`), que l'API appelle aussi.
- Les règles « qui peut voir / modifier cet objet » sont dans le modèle (`visiblePar($user)`, `modifiablePar($user)`)
  ou dans une `Policy` (`app/Policies`).

## 2. Les portes d'entrée (routes et middleware)

| Fichier | Groupe | Middleware appliqués |
|---|---|---|
| `routes/web.php` | pages publiques | connexion, installation (bloquée dès qu'un compte existe), `/up` |
| `routes/web.php` | `espace-client/*` | invitation et fichiers signés du portail client (l'application client est une page unique) |
| `routes/web.php` | tout le reste | `auth`, `inactivite`, `compte_actif`, `confidentialite`, `deux_facteurs`, puis `droit:module[,w]` par groupe |
| `routes/api.php` | `/api/connexion`, `/api/deploiement`, `/api/planificateur`, santé | limiteurs (`throttle`) ; le déploiement exige `DEPLOY_TOKEN` |
| `routes/api.php` | `/api/client/*` | `auth:sanctum`, `espace_client` (jeton d'un client uniquement) |
| `routes/api.php` | `/api/*` personnel | `auth:sanctum`, `personnel`, `compte_actif`, `confidentialite`, `idempotence`, puis `droit:...` |
| `routes/console.php` | tâches planifiées | voir § 6 |

Middleware maison (`app/Http/Middleware`, alias déclarés dans `bootstrap/app.php`) :

| Alias | Classe | Rôle |
|---|---|---|
| `droit:module[,w]` | `Droit` | refuse (403) si le profil n'a pas le droit de lecture (`r`, par défaut) ou d'écriture (`w`) |
| `deux_facteurs` | `ExigeDeuxFacteurs` | direction, financier et admin doivent activer la double authentification |
| `compte_actif` | `CompteActif` | un compte désactivé perd l'accès immédiatement (session et jetons) |
| `confidentialite` | `ExigeConfidentialite` | tant que la politique en vigueur n'est pas acceptée, rien d'autre n'est possible |
| `inactivite` | `DeconnexionInactivite` | déconnexion après X minutes sans action (paramètre `inactivite_minutes`) |
| `idempotence` | `Idempotence` | une saisie mobile renvoyée avec le même `Idempotency-Key` n'est exécutée qu'une fois |
| `personnel` | `Personnel` | refuse l'API interne aux jetons de l'espace client |
| `espace_client` | `EspaceClient` | n'accepte que les comptes clients actifs |
| (global) | `EnTetesSecurite` | en-têtes de sécurité (CSP avec nonce, etc.) sur toutes les réponses |

Commande utile : `php artisan route:list --except-vendor` (environ 360 routes).

## 3. Droits et profils

- Profils : `User::ROLES` = direction, commercial, financier, chef_projet, technicien, secretariat, admin.
  Les clients ont un modèle à part (`CompteClient`) et n'accèdent qu'à l'espace client.
- Modules et droits par défaut : `app/Support/Permissions.php`.
  - `MODULES` : clé → [libellé, explication, type, avec portée ?].
  - Types : `niveaux` (aucun / lecture / ecriture), `lecture`, `oui`.
  - Portée : `miens`, `service` ou `tout`, pour les modules qui la gèrent (prospects, projets, maintenance…).
  - `DEFAUTS` : valeur de chaque module pour chaque profil. L'admin peut les surcharger (table `permissions`).
  - `VOIT_TOUT` (direction) : au moins la lecture de chaque module, portée `tout`, quels que soient les choix de l'admin
    (appliqué dans `Permissions::matrice()`). Seul le droit de modifier se règle ; les autorisations d'agir (`ACTIONS` :
    faire une demande, valider une dépense) restent réglables. Les conversations privées de la messagerie et les réunions
    où l'on n'est pas invité restent privées.
- Dans le code :
  - `$user->peut('module', 'r'|'w')` répond oui ou non ;
  - `$user->perimetre('module')` donne la portée, utilisée par les requêtes de liste (`Tiers::visibles`, `Courrier::visibles`, `Intervention::visibles`…).
- Le module spécial `admin` est réservé au profil admin.

## 4. Où trouver chaque domaine

| Domaine | Contrôleur web | API mobile | Règles (`Support`) / modèles principaux |
|---|---|---|---|
| Tableau de bord, recherche | `DashboardController`, `RechercheController` | `OutilsApiController` | `TableauDeBord`, `Notifications` |
| Prospects, opportunités, devis | `ProspectController`, `OpportuniteController`, `DevisController`, `ProspectionController` | `ProspectApiController`, `ProspectionApiController` | `Vente`, `Prospection`, `Historique` (fil complet de la fiche : échanges, courriers, devis, factures) ; `Tiers`, `Opportunite`, `Devis` |
| Projets, tâches, planning | `ProjetController`, `TacheController`, `PlanningController` | `ProjetApiController` | `Projet`, `Tache` (`bloquee()`, `visiblePar`) |
| Trésorerie, factures, rapprochement | `TresorerieController`, `FactureController`, `RapprochementController` | `BureauApiController` | `Caisse`, `Avoirs` ; `Facture`, `Operation` |
| Demandes de dépense | `DemandeController` | `DemandeApiController` | `DemandeRequest` |
| Stock | `StockController` | `StockApiController` | `Stock` (coût moyen pondéré, verrou sur l'article) |
| Achats et fournisseurs | `AchatController` | `AchatApiController` | `Achats` ; `BonCommande`, `FactureFournisseur` |
| Maintenance et SAV | `ParcController`, `InterventionController` | `InterventionApiController` | `Maintenance` ; `ContratMaintenance`, `Equipement`, `Intervention` |
| Courrier | `CourrierController` | `CourrierApiController` | `Courrier::visibles`, `Courrier::accuseAttendu` (envoi et accusé de réception) |
| Messagerie interne | `MessagerieController` | `MessagerieApiController` | `Messagerie` (annonces, groupes, sondages, vocaux) |
| Salle de réunion (LiveKit) | `ReunionController` | `ReunionApiController` | `Reunions`, `Visio` |
| Espace client | `EspaceClientController`, `ComptesClientsController` | `EspaceClientApiController` | `EspaceClient` (le client ne voit jamais coûts ni tâches internes) |
| Comptes, sécurité, 2FA, biométrie | `AuthController`, `SecuriteController`, `BiometrieController`, `AdminController` | `SessionApiController` | `Connexion` (verrouillage après 5 échecs), `DeuxFacteurs` (TOTP) |
| Fichiers et PDF | `FichierController`, `PdfController` | — | disque privé `storage/app/private` |
| Notifications | `PushController` | idem | `Notifier` (e-mail), `WhatsApp`, `Push` (Web Push + Expo), `Attributions` |
| Exploitation | `DeploiementController`, `SanteController` | — | `Sauvegarde`, `AlerteErreur`, `VersionPhp` |

Autres dossiers :
- `app/Http/Requests` : validations réutilisées (`TiersRequest`, `DemandeRequest`, `PaiementFactureRequest`) ;
- `app/Policies` : autorisations par objet (projet, tâche, tiers, courrier, contrats, équipements, interventions) ;
- `app/Mail/MessageErp` : gabarit unique des e-mails ;
- `database/seeders` : `ReferenceSeeder` (données de base), `DemoSeeder` (comptes et données de démonstration).

## 5. Authentification

| Canal | Mécanisme | Particularités |
|---|---|---|
| Web (personnel) | session Laravel | 2FA obligatoire pour direction, financier, admin. En local, les comptes `@demo.local` en sont dispensés. Déconnexion après inactivité. |
| Mobile (personnel) | jeton Sanctum (`/api/connexion`) | jeton gardé dans SecureStore ; connexion par empreinte possible (`BiometrieController`) ; jetons expirés purgés chaque jour ; changement de mot de passe dans « Mon compte » (`POST /api/mot-de-passe` : ce téléphone reste connecté, les autres appareils et les clés d'empreinte sont révoqués) |
| Espace client | jeton Sanctum d'un `CompteClient` | invitation par la seule adresse e-mail ; lien personnel valable `EspaceClient::HEURES_INVITATION` (72 h), seule son empreinte sha256 est stockée. Le lien `https://…/espace-client/invitation/{jeton}` ouvre l'application (liens d'application, ou bouton `ekengepilote://invitation/{jeton}` de la page web) sur l'écran `DefinirMotDePasse` ; API publique `GET/POST /api/client/invitation/{jeton}` et `/renvoyer` (lien expiré : nouveau lien envoyé à l'adresse du compte). Règle de mot de passe propre (`EspaceClient::regleMotDePasse`) |
| Déploiement | jeton `DEPLOY_TOKEN` (≥ 20 caractères, comparaison `hash_equals`) | renvoie 404 si le jeton manque ou est faux |

Une 2FA est considérée active quand `deux_facteurs_actif_le` **et** `deux_facteurs_secret` sont remplis.

## 6. Tâches planifiées (`routes/console.php`)

Elles nécessitent une tâche cron sur le serveur qui appelle `php artisan schedule:run` chaque minute
(ou l'adresse `/api/planificateur` protégée par jeton, voir `DEPLOIEMENT.md`).

| Heure | Commande | Effet |
|---|---|---|
| 02:30 chaque jour | `erp:sauvegarde` | sauvegarde de la base (zip dans `storage/app/private`) |
| 03:00 le dimanche | `erp:sauvegarde --complete` | base + pièces jointes + clé |
| 06:30 | `erp:visites` | crée les visites préventives de la semaine (contrats de maintenance) |
| 07:00 | `erp:rappels` | récapitulatif quotidien personnalisé |
| 07:00 | `erp:prospection` | actions de prospection du jour et du lendemain pour chaque commercial |
| 14:00 | `erp:rappel-apres-midi` | ce qui reste à faire aujourd'hui |
| chaque jour | `sanctum:prune-expired` et purge de `requetes_traitees` (> 7 jours) | nettoyage |

## 7. Configuration (`.env`)

Le modèle de production est `backend/.env.production.example` (sans aucune valeur secrète). Clés propres à l'ERP :

| Clé | Rôle | Si absente |
|---|---|---|
| `DEPLOY_TOKEN` | protège `/api/deploiement` et `/api/planificateur` | les deux adresses répondent 404 |
| `LIVEKIT_URL`, `LIVEKIT_API_KEY`, `LIVEKIT_API_SECRET` | salle de réunion audio et partage d'écran | la salle indique qu'elle n'est pas configurée (`Visio::configuree()`) |
| `WHATSAPP_MODE` (`log` ou `meta`), `WHATSAPP_TOKEN`, `WHATSAPP_NUMERO_ID`, `WHATSAPP_MODELE`… | notifications WhatsApp | `log` : rien n'est envoyé, le message est seulement journalisé |
| `WEBPUSH_PUBLIC_KEY`, `WEBPUSH_PRIVATE_KEY` | notifications dans le navigateur | pas de notification navigateur |
| `EXPO_ACCESS_TOKEN` | notifications vers les téléphones | envoi sans jeton (accepté par Expo s'il n'est pas exigé) |
| `ANDROID_CERT_SHA256`, `APPLE_TEAM_ID` | `/.well-known/assetlinks.json` et `apple-app-site-association` : le lien d'invitation ouvre directement l'application | 404 : la page web du lien affiche le bouton « Ouvrir dans l'application » |
| `MAIL_*` | e-mails | un échec d'envoi est journalisé, jamais bloquant (`Notifier`) |

Les paramètres modifiables sans redéploiement (devise, inactivité, coordonnées de l'entreprise…) sont dans la table
`parametres`, lus par `Erp::param()`.

## 8. Tests

```bash
cd backend
php artisan test --compact                     # SQLite en mémoire, environ 30 s
DB_CONNECTION=mysql DB_DATABASE=erp_test php artisan test --compact   # comme la production
vendor/bin/pint --dirty                        # style
```

- `tests/Feature/*` : un fichier par domaine. Chaque fonctionnalité teste le cas autorisé **et** les refus (403).
- `tests/Feature/ToutesLesPagesTest.php` : filet de sécurité global.
  1. Il remplit la base de démonstration (`DemoSeeder`) et crée au moins un objet de chaque type par les vrais formulaires.
  2. Il ouvre **chaque page GET** de l'application avec **chacun des 7 profils**, soit environ 940 visites.
  3. Il échoue si une page renvoie une erreur serveur (≥ 500).

  Quand on ajoute une route avec un paramètre qui n'est pas un modèle (jeton, nom de fichier…), il peut falloir compléter
  `VALEURS_LIBRES` ou `PARAMETRES` dans ce test.
- **Chargement paresseux interdit hors production** : `AppServiceProvider` active `Model::preventLazyLoading()`.
  - Une relation lue dans une boucle sans avoir été chargée lève une erreur en local et pendant les tests.
  - Correction : ajouter la relation dans `with([...])` ou `load([...])` du contrôleur.
  - En production, rien ne change pour l'utilisateur.

## 9. Mise en ligne

- `developpement` → demande de fusion → `main`. La fusion sur `main` lance `.github/workflows/deploiement.yml`, qui fait
  tests MySQL puis envoi FTP et appel de `/api/deploiement` (migrations, caches).
  Ce workflow ne fonctionne que si le compte GitHub Actions est actif.
- Paquet manuel : `scripts/construire-paquet-lws.sh` → `erp-lws.zip` (voir `DEPLOIEMENT.md`).
- Contrôles qualité (`.github/workflows/qualite.yml`) : Pint, tests, Larastan (`backend/phpstan.neon`, niveau 5, non bloquant pour l'instant).
