# Ekenge Pilote

L'application métier de Shalom Ekenge Services (Matadi, RDC) : prospects et clients, trésorerie, projets, courrier et stock, sur le web et sur mobile.

Gestion des prospects, de la trésorerie et des projets.

- `backend/` — serveur et interface web, en **Laravel 13** (PHP 8.3). Il fournit aussi l'API de l'application mobile.
- `mobile/` — application Android et iOS, en **React Native (Expo)**.

Documentation : [architecture du code](docs/ARCHITECTURE.md) · [guide de maintenance](CONTRIBUTING.md) · [mise en ligne](DEPLOIEMENT.md) · [audit de production](docs/AUDIT-PRODUCTION.md) · [charte d'interface](docs/charte-interface.md)

## Démarrer le serveur (essai sur un ordinateur)

```bash
cd backend
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate
php artisan serve
```

Ouvrez ensuite http://localhost:8000 : le premier écran crée le compte administrateur.
L'administrateur crée ensuite les utilisateurs, les comptes de trésorerie (caisses, banques, mobile money) et le catalogue de services.

Pour découvrir l'application avec des données fictives, sur une base vide :

```bash
php artisan migrate:fresh
php artisan db:seed --class=DemoSeeder
```

Comptes de démonstration : `admin@demo.local`, `direction@demo.local`, `commercial@demo.local`, `financier@demo.local`, `chef_projet@demo.local`, `technicien@demo.local`, `secretariat@demo.local` — mot de passe `Demo-2026!`. Ne lancez jamais cette commande sur la base réelle.

À la première connexion, les profils **Direction**, **Caissier / Financier** et **Administrateur** doivent activer la double authentification : installez Google Authenticator ou Microsoft Authenticator sur votre téléphone et scannez le QR code affiché. Les profils Commercial et Chef de projet peuvent l'activer s'ils le souhaitent (menu « Ma sécurité »).

Tests automatiques :

```bash
php artisan test
```

## Démarrer l'application mobile

```bash
cd mobile
npm install
npx expo start
```

Scannez le QR code avec l'application Expo Go. L'application se connecte à `https://app.shalomekenge.com`. Pour un essai sur un serveur local, lancez le serveur avec `php artisan serve --host=0.0.0.0` puis Expo avec `EXPO_PUBLIC_SERVEUR=http://192.168.1.10:8000 npx expo start` (adresse de votre ordinateur) ; ne faites jamais d'essais sur le serveur réel.

Pour produire le fichier d'installation Android (APK/AAB) ou iOS, il faut un compte Expo et la commande `eas build`.

## Double authentification

- Obligatoire pour la direction, le financier et l'administrateur : sans elle, ces profils ne voient que la page « Ma sécurité », et l'application mobile refuse la connexion.
- À l'activation, 8 codes de secours sont affichés une seule fois : à imprimer et ranger. Chacun permet une connexion sans téléphone.
- Téléphone perdu et plus de codes de secours : un administrateur clique sur « Réinitialiser » dans Administration ; l'utilisateur configure à nouveau son application à la connexion suivante.
- Les codes faux comptent comme des échecs de connexion : 5 échecs verrouillent le compte 15 minutes.
- L'heure du serveur et celle du téléphone doivent être justes (à une minute près).

## E-mails

Par défaut (`MAIL_MAILER=log`), les e-mails ne partent pas : ils sont écrits dans `backend/storage/logs/laravel.log`. Pour les envoyer, renseignez le serveur SMTP de votre messagerie dans `backend/.env`, par exemple :

```
MAIL_MAILER=smtp
MAIL_HOST=smtp.votre-hebergeur.com
MAIL_PORT=587
MAIL_USERNAME=erp@votre-entreprise.com
MAIL_PASSWORD=le-mot-de-passe
MAIL_FROM_ADDRESS="erp@votre-entreprise.com"
```

(Avec Gmail : `smtp.gmail.com`, port 587, et un « mot de passe d'application » créé dans les réglages de sécurité du compte Google.)

Vérifiez ensuite avec le bouton **Administration → Envoyer un e-mail de test**.

E-mails envoyés par l'ERP :

| Quand | À qui |
| --- | --- |
| Demande de dépense au-dessus du seuil | Direction et administrateurs |
| Décision sur une demande | Le demandeur ; le financier si elle est approuvée |
| Jalon de projet atteint | Financier et administrateurs, avec le lien pour créer la facture |
| Chaque matin à 7 h | Chaque utilisateur : ses relances, tâches en retard, budgets en alerte ; pour le financier, factures en retard, dettes à payer, comptes sous le seuil. Rien n'est envoyé s'il n'y a rien à signaler |
| Sur demande | Le client : devis ou facture en PDF joint (bouton « Envoyer … par e-mail ») |

Chaque utilisateur peut couper ces e-mails dans « Ma sécurité ».

Le récapitulatif du matin est lancé par le planificateur de Laravel. En production, ajoutez cette ligne à la crontab du serveur :

```
* * * * * cd /chemin/vers/backend && php artisan schedule:run >> /dev/null 2>&1
```

Pour voir le récapitulatif sans rien envoyer : `php artisan erp:rappels --apercu`.

## Notifications WhatsApp

Chaque utilisateur choisit dans « Ma sécurité » de recevoir ses notifications par e-mail, sur WhatsApp, ou les deux, et y saisit son numéro au format international (`+243…`). Les mêmes notifications que par e-mail sont envoyées (demandes de dépense, décisions, jalons à facturer, commentaires, récapitulatif du matin), en version courte avec un lien vers l'ERP. Les devis et factures destinés aux clients restent envoyés par e-mail, avec le PDF.

Par défaut (`WHATSAPP_MODE=log`), rien n'est envoyé : les messages sont écrits dans `backend/storage/logs/laravel.log`. Pour les envoyer réellement, l'ERP utilise l'API officielle « WhatsApp Cloud » de Meta :

1. Créez un compte sur business.facebook.com, puis une application de type « Business » sur developers.facebook.com et ajoutez-lui le produit **WhatsApp**.
2. Ajoutez le numéro de téléphone de l'entreprise (un numéro qui n'est pas déjà utilisé dans l'application WhatsApp classique) et relevez son **identifiant de numéro** (« Phone number ID »).
3. Créez un **jeton d'accès permanent** (utilisateur système, autorisation `whatsapp_business_messaging`).
4. Dans le gestionnaire WhatsApp, créez un **modèle de message** : nom `notification_erp`, catégorie « Utilitaire », langue « Français », corps :

   ```
   Notification ERP : {{1}}

   {{2}}

   Message automatique de Shalom Ekenge Services.
   ```

   Attendez son approbation par Meta.
5. Renseignez `backend/.env` :

   ```
   WHATSAPP_MODE=meta
   WHATSAPP_TOKEN=le-jeton-permanent
   WHATSAPP_NUMERO_ID=identifiant-du-numero
   WHATSAPP_MODELE=notification_erp
   WHATSAPP_LANGUE=fr
   WHATSAPP_VERSION=v21.0
   ```

   `WHATSAPP_VERSION` est la version de l'API indiquée dans le tableau de bord de votre application Meta.
6. Vérifiez avec le bouton **Ma sécurité → M'envoyer un WhatsApp de test**. En cas de refus, le motif donné par Meta est écrit dans `storage/logs/laravel.log`.

Meta facture les messages envoyés à l'initiative de l'entreprise, selon le pays du destinataire : consultez sa grille tarifaire avant d'activer l'envoi. Un échec d'envoi ne bloque jamais l'action en cours dans l'ERP.

## PDF

Devis, factures, reçus et rapports d'avancement se téléchargent en PDF depuis leur page (bouton « Télécharger le PDF »). Les coordonnées et mentions légales viennent d'Administration → Paramètres de l'entreprise.

## Mise en production

- Hébergement avec PHP 8.3, HTTPS obligatoire.
- Dans `.env` : `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://…` (utilisée dans les liens des e-mails), `SESSION_SECURE_COOKIE=true`, `APP_TIMEZONE=Africa/Kinshasa` (ou `Africa/Lubumbashi`).
- Réglages e-mail (voir plus haut) et ligne de crontab pour le récapitulatif quotidien.
- Base de données : SQLite convient pour démarrer ; passez à MySQL ou PostgreSQL (`DB_CONNECTION`) au-delà d'une dizaine d'utilisateurs simultanés.
- Sauvegarde quotidienne de la base et du dossier `storage/app` (pièces jointes) vers un autre site.

## Ce qui est couvert

| Module | Fonctions |
| --- | --- |
| Tableau de bord | Indicateurs par mois, trimestre ou année, comparés à la période précédente |
| Socle | Cinq profils et leurs droits, double authentification (obligatoire pour direction, financier, administrateur) avec codes de secours, verrouillage après 5 échecs, journal d'audit, paramètres, sauvegarde |
| WhatsApp | Mêmes notifications que par e-mail, au choix de chaque utilisateur, par l'API officielle de Meta |
| E-mails | Alertes (dépenses à valider, décisions, jalons à facturer), récapitulatif quotidien, envoi des devis et factures au client avec PDF |
| PDF | Devis, factures, reçus, rapports d'avancement |
| Prospects | Fiches, détection de doublons, pipeline par étapes avec glisser-déposer, échanges, relances, devis, conversion gagné → client + projet, motif de perte, import/export CSV, rapports |
| Trésorerie | Comptes USD/CDF, taux du jour, encaissements et décaissements avec justificatif, transferts et change, factures, paiements partiels, reçus, échéancier, dettes fournisseurs, validation des dépenses au-delà d'un seuil, clôture de caisse, rapprochement bancaire avec import du relevé, prévisionnel 3 mois, comparaison prévu / réalisé par catégorie, rapports, annulation par écriture inverse |
| Projets | Fiche, phases, tâches (liste, tableau, Gantt, calendrier), dépendances entre tâches, commentaires, temps passé, charge par personne, modèles de projet, jalons de facturation, budget par poste, dépenses réelles issues de la trésorerie, alertes 80 % et 100 %, rentabilité, documents, rapport d'avancement |
| Transverse | Recherche globale (limitée aux droits du profil), calendrier commun des échéances |
| Mobile | Tableau de bord avec choix de la période, photo du justificatif jointe aux demandes de dépense (aussi hors connexion), prospects (création, échanges, relances, appel), demandes de dépense et validation, projets, fiche de tâche (état, dépendance, commentaires, temps passé), Gantt, calendrier, recherche globale, charge par personne, saisie hors connexion envoyée au retour du réseau |

## Rapprochement bancaire

Menu Trésorerie → Rapprochement bancaire. Exportez le relevé de votre banque en CSV avec les colonnes `date ; libellé ; montant` (montant négatif pour une sortie) ou `date ; libellé ; débit ; crédit`. À l'import, chaque ligne de même montant qu'une écriture de l'ERP, à 5 jours près, est rapprochée automatiquement ; le reste se pointe à la main. Le « solde pointé » doit être égal au solde du relevé.

## Reste à faire par rapport au cahier des charges

- Notifications par SMS (les e-mails et WhatsApp sont faits).
- WhatsApp : l'envoi réel reste à vérifier avec votre compte Meta ; il n'a été testé qu'en simulation.
- Application mobile : restent sur le web seulement la planification des tâches (dates, dépendances, modèles), les devis, la facturation, le rapprochement bancaire et le prévu / réalisé.
- Fichier d'installation Android / iOS à produire avec un compte Expo (`eas build`).
