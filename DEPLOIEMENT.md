# Mise en ligne sur LWS (app.shalomekenge.com)

La mise en ligne est automatique : à chaque envoi sur la branche `main`, GitHub lance les tests puis envoie le serveur (`backend/`) sur votre hébergement LWS. Vos identifiants LWS ne sont enregistrés que dans les « secrets » du dépôt GitHub : ils ne figurent ni dans le code ni dans une conversation.

Tant que les secrets ne sont pas enregistrés, rien n'est envoyé chez LWS.

## Ce que vous devez faire, une seule fois

### 1. Dans le LWS Panel

1. **Version de PHP** : choisissez PHP **8.3 ou plus** pour le domaine (rubrique de configuration PHP). L'ERP ne démarre pas avec une version plus ancienne.
2. **Base de données** : créez une base MySQL vide. Notez le nom de la base, l'utilisateur, le mot de passe et le serveur (hôte).
3. **Compte FTP** : relevez le serveur FTP, l'identifiant et le mot de passe.
4. **Sauvegardez le CRM actuel** (fichiers et base) avant l'étape 4 ci-dessous : il ne sera plus accessible ensuite.

### 2. Dans GitHub : enregistrer les secrets

Dépôt `shalom-erp` → **Settings** → **Secrets and variables** → **Actions** → **New repository secret**. Créez ces huit secrets :

| Nom du secret | Valeur |
| --- | --- |
| `FTP_SERVER` | Serveur FTP indiqué par LWS |
| `FTP_USERNAME` | Identifiant FTP |
| `FTP_PASSWORD` | Mot de passe FTP |
| `DB_HOST` | Serveur de la base de données indiqué par LWS |
| `DB_DATABASE` | Nom de la base |
| `DB_USERNAME` | Utilisateur de la base |
| `DB_PASSWORD` | Mot de passe de la base |
| `DEPLOY_TOKEN` | Une longue phrase que vous inventez (30 caractères ou plus, lettres et chiffres). Gardez-la : elle sert aussi à l'étape 5 |

Réglages facultatifs, dans l'onglet **Variables** du même écran :

| Nom | À renseigner si… | Valeur par défaut |
| --- | --- | --- |
| `FTP_DOSSIER` | le dossier web de votre compte FTP ne s'appelle pas `htdocs` | `htdocs/erp/` |
| `FTP_PROTOCOLE` | l'envoi échoue en connexion chiffrée : mettez `ftp` | `ftps` |
| `APP_URL` | l'adresse du site change | `https://app.shalomekenge.com` |

### 3. Lancer la première mise en ligne

Dépôt → onglet **Actions** → **Tests et mise en ligne** → **Run workflow**.

- Le premier envoi transfère plusieurs milliers de fichiers : comptez de 20 à 60 minutes. Les suivants n'envoient que les fichiers modifiés.
- **La dernière étape (« Mettre à jour la base de données ») sera en rouge : c'est normal** tant que le sous-domaine affiche encore le CRM.

### 4. Faire pointer le sous-domaine vers l'ERP

Dans le LWS Panel, modifiez le dossier cible du sous-domaine `app.shalomekenge.com` : il doit pointer sur **`erp/public`** (à l'intérieur de `htdocs`). C'est à ce moment que le CRM est remplacé. Ses fichiers ne sont pas effacés : pour revenir en arrière, il suffit de refaire pointer le sous-domaine sur son ancien dossier.

Puis relancez **Run workflow** : toutes les étapes doivent être vertes. Ouvrez ensuite https://app.shalomekenge.com : la première page vous fait créer le compte administrateur.

### 5. Programmer le récapitulatif quotidien

Dans le LWS Panel, créez une tâche planifiée (cron) qui appelle **une fois par heure** l'adresse suivante, en remplaçant `VOTRE-PHRASE` par la valeur de `DEPLOY_TOKEN` :

```
https://app.shalomekenge.com/api/planificateur?jeton=VOTRE-PHRASE
```

Le récapitulatif par e-mail et WhatsApp part au premier appel après 7 h, une seule fois par jour. Le même appel crée les visites préventives des contrats de maintenance de la semaine à venir.

## Autre méthode : installation manuelle, sans GitHub Actions

À utiliser si GitHub refuse de lancer la mise en ligne (par exemple pour un problème de facturation du compte). Il faut le paquet `erp-lws.zip`, qui contient l'ERP et ses bibliothèques. Pour le reconstruire à partir du dernier commit : `scripts/construire-paquet-lws.sh` (PHP et Composer requis).

1. **LWS Panel** : PHP 8.3 ou plus, une base MySQL vide, et une sauvegarde du CRM actuel.
2. **Déposer le paquet** : avec le gestionnaire de fichiers du LWS Panel, envoyez `erp-lws.zip` dans le dossier web (`htdocs`) et décompressez-le. Vous obtenez un dossier `erp`. Supprimez ensuite le fichier zip du serveur. Si le gestionnaire ne décompresse pas les archives, décompressez le zip sur votre ordinateur et envoyez le dossier `erp` avec FileZilla (comptez 30 à 60 minutes).
3. **Remplir la configuration** : ouvrez le fichier `erp/.env` avec l'éditeur du gestionnaire de fichiers (affichez les fichiers cachés s'il n'apparaît pas) et remplacez les cinq `A_REMPLIR` : serveur, nom, utilisateur et mot de passe de la base, puis `DEPLOY_TOKEN`, une longue phrase de votre invention (30 caractères ou plus, lettres et chiffres seulement).
4. **Bascule** : faites pointer le sous-domaine `app.shalomekenge.com` sur le dossier `erp/public`.
5. **Créer les tables** : ouvrez dans votre navigateur l'adresse suivante, tapez votre phrase dans le champ « Phrase secrète » puis cliquez sur « Lancer la mise à jour ». La page doit afficher « Mise à jour terminée ». La phrase ne se met plus dans l'adresse : elle resterait dans l'historique du navigateur et dans les journaux du serveur.

   ```
   https://app.shalomekenge.com/api/deploiement
   ```

6. Ouvrez https://app.shalomekenge.com et créez le compte administrateur, puis programmez la tâche planifiée (étape 5 plus haut).

Sur une installation déjà en place, ajoutez la ligne `SESSION_ENCRYPT='true'` dans `erp/.env` (les utilisateurs devront se reconnecter une fois).

Pour une mise à jour ultérieure par cette méthode : remplacez les dossiers `app`, `bootstrap`, `config`, `database`, `lang`, `public`, `resources`, `routes` et `vendor` par ceux du nouveau paquet, **sans toucher à `.env` ni à `storage`**, puis rouvrez l'adresse de l'étape 5 et tapez la phrase.

## Ensuite

- **Mises à jour** : chaque modification envoyée sur `main` est testée puis mise en ligne toute seule, base de données comprise.
- **E-mails** : ajoutez les secrets `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD` et `MAIL_FROM_ADDRESS` (ceux de votre messagerie LWS), puis relancez la mise en ligne. Sans eux, les e-mails sont seulement écrits dans le journal du serveur.
- **WhatsApp** : ajoutez les secrets `WHATSAPP_TOKEN` et `WHATSAPP_NUMERO_ID` (voir le README).
- **Application mobile** : elle est reliée d'office à `https://app.shalomekenge.com` (aucune adresse à saisir). Après une mise à jour de l'application, recompilez l'APK (`eas build -p android --profile production`).
- **Sauvegardes intégrées** : la tâche planifiée (appelée chaque heure) crée la nuit une sauvegarde de la base chaque jour (14 conservées) et une sauvegarde complète — base, pièces jointes, clé — chaque semaine (4 conservées). Elles se téléchargent dans *Administration → Sauvegardes*. **Téléchargez une sauvegarde complète au moins une fois par mois et gardez-la hors du serveur.**
- **Restaurer** : créez une base MySQL vide, importez `base.sql` avec phpMyAdmin (onglet « Importer »), recopiez `fichiers/` dans `erp/storage/app/private/` et `cle/.cle` dans `erp/storage/app/.cle`, mettez les identifiants de la nouvelle base dans `erp/.env`, puis ouvrez l'adresse de déploiement. Procédure testée : contenu identique après restauration.
- **Sauvegardes LWS** : activez aussi la sauvegarde automatique de l'hébergeur (double sécurité).
- **Surveillance** : créez un contrôle gratuit sur UptimeRobot (ou Better Stack) sur l'adresse `https://app.shalomekenge.com/api/sante`, toutes les 5 minutes : vous êtes prévenu si le site ou la base ne répond plus. Les erreurs graves du serveur sont aussi envoyées par e-mail aux administrateurs (une fois par heure au plus pour la même erreur), dès que l'envoi d'e-mails est configuré. Le dossier `erp/storage/app` contient les pièces jointes et la clé de chiffrement : sans cette clé, la double authentification des utilisateurs devrait être refaite.

## Notifications push

Les notifications (tâche confiée, dépense à valider, décision, commentaire, courrier, récapitulatif du matin) partent aussi en notification push, selon la case « Les recevoir en notification push » de *Ma sécurité*.

- **Web** : rien à configurer. Les clés de chiffrement (VAPID) sont créées automatiquement au premier usage et gardées dans la base, la clé privée chiffrée. Chaque utilisateur clique sur « Activer les notifications ici » dans *Ma sécurité* ; le navigateur demande son accord. À la déconnexion, le navigateur est désabonné. Le site doit être en HTTPS (c'est le cas).
- **Application Android** : il faut une fois un projet Firebase (gratuit) pour que Google achemine les notifications.
  1. Sur https://console.firebase.google.com : créez un projet, ajoutez une application Android de nom de paquet `cd.shalomekenge.erp`, téléchargez `google-services.json` et placez-le dans le dossier `mobile/` (il est pris en compte automatiquement à la compilation).
  2. Dans Firebase › Paramètres du projet › Comptes de service : « Générer une nouvelle clé privée » (fichier JSON). Ne l'envoyez à personne et ne le mettez pas dans le dépôt.
  3. Sur https://expo.dev › projet *shalom-erp* › Credentials › Android › « FCM V1 service account key » : déposez ce fichier.
  4. Recompilez l'APK (`eas build -p android --profile test`). Au premier lancement, l'application demande l'autorisation d'afficher des notifications.
- **Confidentialité** : sur le web, le contenu est chiffré pour le seul navigateur destinataire. Sur le téléphone, la notification transite par Expo et Google : elle n'indique donc que la catégorie (« Nouvelle tâche ») ; le détail s'affiche en ouvrant l'application.
- **Essai** : *Ma sécurité* › « M'envoyer une notification d'essai ».
- **Sur le téléphone** : *Compte* › « Notifications du téléphone » indique si elles fonctionnent (Activées, Refusées, Non disponibles). « Non disponibles » = l'APK a été compilé sans Firebase (étapes 1 à 4 ci-dessus) ou sans le projet Expo relié (`extra.eas.projectId`, ajouté par `eas init`). « M'envoyer une notification d'essai » attend la réponse de Google (quelques secondes) : s'il répond « clé du compte de service Firebase non déposée », refaites l'étape 3 ; aucune nouvelle compilation n'est nécessaire.
- **Rappels** : à 7 h le récapitulatif (« Aujourd'hui : 2 relances à faire, 1 tâche ») et le programme de prospection ; à 14 h, un second rappel si des relances ou actions du jour ne sont pas encore faites.

## En cas de problème

| Symptôme | Cause probable |
| --- | --- |
| Étape « Envoyer les fichiers » en échec | Identifiants FTP erronés, ou connexion chiffrée refusée : créez la variable `FTP_PROTOCOLE` = `ftp` |
| Page blanche ou erreur 500 | Version de PHP inférieure à 8.3, ou identifiants de la base erronés. Le détail est dans `erp/storage/logs/` |
| Le site affiche la liste des fichiers ou le CRM | Le sous-domaine ne pointe pas sur `erp/public` |
| Étape « Mettre à jour la base » : réponse 404 | Le sous-domaine ne pointe pas encore sur l'ERP, ou `DEPLOY_TOKEN` a changé sans nouvelle mise en ligne |

## Ce qui n'a pas pu être vérifié à l'avance

L'ERP a été testé sur une base MySQL et en configuration de production, mais pas sur votre hébergement : la connexion FTP, le nom du dossier web (`htdocs`), le choix du dossier d'un sous-domaine et les tâches planifiées dépendent de votre offre LWS.
