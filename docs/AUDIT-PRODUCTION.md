# Audit de mise en production — Ekenge Pilote

Audit du 17/11/2026 sur la version `main` (serveur Laravel 13, application Expo SDK 58).
Méthode : lecture du code, outils automatiques (Pint, `composer audit`, `npm audit`, TypeScript), 52 tests sur SQLite
et MySQL, parcours automatique de toutes les pages web et mobiles avec les 7 profils, mesures de temps de réponse,
essais de pannes (réseau coupé, serveur en maintenance).

## 1. Synthèse

| Domaine | État | Commentaire |
|---|---|---|
| Sécurité applicative | 🟢 Bon | Droits au moindre privilège vérifiés côté serveur, 2FA, journal, en-têtes, fichiers privés. |
| Sécurité d'exploitation | 🟠 À compléter | Sauvegardes, supervision et procédure d'incident à mettre en place côté LWS. |
| Maintenabilité | 🟢 Bon | Code structuré, tests, intégration continue, documentation ; quelques dettes listées. |
| Performance | 🟢 Bon | Pages en ~30 ms (médiane), PDF allégés ; à surveiller quand les données grossiront. |
| Prêt pour la production | 🟠 Oui, sous conditions | Faire les 6 actions « bloquantes » de la section 5 avant d'ouvrir aux employés. |

## 2. Corrigé pendant l'audit

| Problème | Risque | Correction |
|---|---|---|
| Un compte désactivé gardait l'accès sur les pages sans droit spécifique tant que sa session vivait (cas d'une désactivation hors écran d'administration) | Ancien employé encore connecté | Middleware `CompteActif` : déconnexion immédiate (web) et jeton supprimé (mobile) |
| API mobile sans limite de débit (hors connexion) | Abus, aspiration des données | 300 requêtes/min/utilisateur |
| Fichiers privés exposables par la route de service de Laravel | Accès à une pièce jointe sans contrôle de droits | Désactivée : les fichiers passent uniquement par les contrôleurs |
| 37 colonnes de liaison sans index | Lenteurs quand les données grossissent | Migration d'index (testée SQLite et MySQL, réversible) |
| PDF de 940 Ko (police complète intégrée) | Envois lents, coûteux en données mobiles | 108 Ko, génération 2× plus rapide |
| Saisie hors ligne marquée « refusée » si le serveur répondait 429 ou 5xx (maintenance) | Perte de saisies terrain | Gardée en attente et renvoyée plus tard (vérifié avec un 503 simulé) |
| Sessions non chiffrées en production | Lecture des sessions en cas d'accès à la base | `SESSION_ENCRYPT=true` |
| Style de code hétérogène (43 fichiers) | Revues difficiles | Pint appliqué, contrôle bloquant en intégration continue |
| Paquet LWS construit à la main | Non reproductible par une autre équipe | `scripts/construire-paquet-lws.sh` + modèle `.env.production.example` |
| Dépendances mobiles : 5 alertes modérées | Outils de construction | Expo 58.0.25 : 3 alertes modérées restantes (outils de construction, pas l'application) |
| Pas de guide pour les repreneurs | Reprise lente, erreurs de sécurité | `CONTRIBUTING.md` |

## 3. Sécurité à 360°

### Ce qui est en place
- **Authentification** : mots de passe hachés (bcrypt), limitation des essais par e-mail **et** par adresse, même message
  que le compte existe ou non, temps de réponse constant, verrouillage temporaire, double authentification (TOTP)
  **obligatoire** pour Direction, Financier et Administrateur, codes de secours.
- **Autorisation** : matrice de droits au moindre privilège, vérifiée sur chaque route **et** sur chaque objet ;
  52 tests dont de nombreux refus (403) ; parcours automatique de toutes les pages avec les 7 profils.
- **Séparation des tâches** sur les dépenses : le demandeur ne valide ni ne décaisse ; le valideur ne décaisse pas ;
  justificatif obligatoire pour les sorties directes ; récapitulatif quotidien à la direction.
- **Données** : protection CSRF, échappement systématique dans les vues, requêtes paramétrées, fichiers joints
  sur disque privé avec contrôle du type réel, accès fichier soumis aux droits, `.env` protégé par `.htaccess`.
- **En-têtes HTTP** : CSP, `X-Frame-Options: DENY`, `nosniff`, `Referrer-Policy`, `Permissions-Policy`, HSTS en HTTPS ;
  pages d'erreur sans détail technique ; `APP_DEBUG=false` en production.
- **Mobile** : jeton dans le coffre sécurisé du téléphone (SecureStore), jetons expirant à 30 jours, révocation à la
  désactivation ou au changement de mot de passe, HTTP en clair autorisé seulement dans l'APK de test.
- **Traçabilité** : journal des actions sensibles (argent, droits, utilisateurs, stock).
- **Dépendances** : `composer audit` sans faille connue.

### Risques restants et alternatives

| # | Risque | Gravité | Alternative recommandée |
|---|---|---|---|
| S1 | ~~Pas de sauvegarde automatique testée~~ | ✅ Corrigé | Sauvegardes intégrées (`App\Support\Sauvegarde`, `php artisan erp:sauvegarde`) : base chaque nuit, complète chaque semaine, téléchargement dans l'administration. Restauration testée (MySQL et SQLite : contenu identique). Reste à faire : copie mensuelle hors du serveur. |
| S2 | Le jeton de déploiement passe dans l'adresse (`?jeton=`) pour la tâche planifiée : il apparaît dans les journaux du serveur | Moyenne | Jeton long (40 caractères ou plus), changé tous les 6 mois et dès qu'une personne quitte l'équipe. Si la tâche planifiée LWS accepte une commande, appeler `php artisan erp:rappels` au lieu de l'adresse. |
| S3 | ~~Mot de passe : 8 caractères minimum~~ | ✅ Corrigé | 10 caractères minimum avec lettres et chiffres (`Password::defaults()` dans `AppServiceProvider`), testé. Les mots de passe existants restent valables jusqu'à leur prochain changement. |
| S4 | Pas de « mot de passe oublié » | Faible (sécurité) / moyenne (support) | Réinitialisation par l'administrateur (actuelle) suffit au début ; ajouter un lien par e-mail une fois l'envoi d'e-mails configuré. |
| S5 | ~~La CSP autorisait les scripts en ligne~~ | ✅ Corrigé | Jeton aléatoire par page (*nonce*, directive `@nonce` dans les vues) : un script injecté est bloqué par le navigateur (vérifié). Les styles en ligne restent autorisés (risque faible). |
| S6 | ~~Saisies hors ligne stockées en clair sur le téléphone~~ | ✅ Corrigé | File chiffrée (XSalsa20-Poly1305, tweetnacl) avec une clé propre au téléphone gardée dans le coffre sécurisé (SecureStore) ; ancienne file en clair relue puis rechiffrée ; contenu altéré rejeté. Testé. Reste conseillé : code de verrouillage obligatoire sur les téléphones de l'entreprise. |
| S7 | 2FA facultative pour Commercial, Chef de projet, Technicien, Secrétariat | Moyenne | ✅ Option prête : *Administration → Paramètres → Sécurité des comptes* la rend obligatoire pour tous (téléphones sans 2FA déconnectés, activation exigée). À cocher après 1 à 2 mois d'utilisation. |
| S8 | Modèles en `$guarded = []` (36) | Faible aujourd'hui | Les contrôleurs n'utilisent que des données validées. Pour une équipe plus large, passer progressivement en `$fillable`. |
| S9 | ~~Aucune alerte en cas de panne ou d'erreur~~ | ✅ Corrigé | Adresse de contrôle `/api/sante` (base et stockage, sans détail) pour UptimeRobot ; e-mail aux administrateurs sur erreur grave en production, limité à une fois par heure par erreur. Reste à faire : créer le contrôle UptimeRobot. |
| S10 | Un seul environnement (production) | Moyenne | Un sous-domaine de préproduction (ex. `test.shalomekenge.com`) avec une base séparée pour valider chaque version. |
| S11 | Pas de test d'intrusion externe | Moyenne | Faire passer un scan automatique (OWASP ZAP, gratuit) sur la préproduction, puis un audit externe annuel si le budget le permet. |
| S12 | Dépendances mobiles : alertes modérées dans les outils de construction Expo | Faible | Passer à la prochaine version majeure d'Expo lors de la prochaine compilation de l'application. |
| S13 | ~~Doublons possibles quand la réponse du serveur se perd (3G) et que le téléphone renvoie la saisie~~ | ✅ Corrigé | Clé d'unicité par saisie (UUID généré sur le téléphone) ; le serveur mémorise les requêtes traitées 7 jours et renvoie la réponse d'origine. Vérifié avec une réponse perdue simulée : un seul enregistrement. Les identifiants de la base restent numériques : un passage général aux UUID n'apporterait qu'un gain de sécurité marginal pour un coût élevé. |

## 4. Maintenabilité

### Points forts
- Organisation claire (contrôleurs, modèles, services `Support/`), règles métier partagées entre web et API.
- Droits centralisés (`Permissions`), tests de fonctionnalités incluant les refus, intégration continue
  (tests MySQL + style + failles de dépendances + types TypeScript).
- Documentation : README, DEPLOIEMENT, CHANGELOG, charte d'interface, guide de maintenance, cet audit.

### Dettes à résorber (par ordre de priorité)
1. **Analyse statique PHP** : ✅ Larastan configuré (niveau 5, `backend/phpstan.neon`) et lancé par GitHub Actions, pour l'instant à titre informatif : enregistrer une ligne de base (`phpstan analyse --generate-baseline`) puis le rendre bloquant.
2. **Tests mobiles** : ✅ 9 tests Jest sur `api.ts` (file hors ligne par compte, panne serveur, droits). Prochaine étape : un parcours
   de bout en bout (Maestro ou Detox) sur les écrans critiques (connexion, dépense, tâche).
3. **Typage mobile** : 93 `any`. Typer les réponses de l'API (un fichier `types.ts` partagé par les écrans).
4. **Logique dans les vues** : quelques vues font des requêtes (`layouts/app`, `projets/show`) ; les déplacer dans les
   contrôleurs ou des *view composers*.
5. **Gros contrôleurs** (`CourrierController`, `TresorerieController`, `MobileController` > 300 lignes) : extraire les
   règles métier dans des classes `Support/` ou des *actions* dédiées.
6. **ESLint** pour le mobile : ✅ configuré (`npm run lint`, 0 erreur), bloquant en intégration continue.

## 5. Liste de contrôle avant ouverture

### Bloquant
- [ ] **HTTPS** actif sur `app.shalomekenge.com` (certificat Let's Encrypt du LWS Panel), redirection HTTP → HTTPS.
- [ ] **Sous-domaine pointé sur `erp/public`** ; vérifier que `https://app.shalomekenge.com/.env` renvoie une erreur.
- [ ] **Sauvegardes** quotidiennes activées (base + fichiers) et **une restauration testée**.
- [ ] **Tâche planifiée** LWS (toutes les heures) sur l'adresse du planificateur.
- [ ] **Comptes** : aucun compte de démonstration (`@demo.local`) ; mots de passe personnels ; 2FA activée par
  la direction, la caisse et l'administrateur ; au moins **deux** administrateurs.
- [ ] **Données de départ** : soldes d'ouverture des caisses, banques et mobile money vérifiés par la direction ;
  stock initial compté ; taux du jour.

### Fortement recommandé
- [ ] E-mails configurés (messagerie LWS) et testés ; WhatsApp si utilisé.
- [ ] Surveillance de disponibilité (alerte si le site ne répond plus).
- [ ] Préproduction séparée pour les prochaines versions.
- [ ] Formation courte par profil (30 min) et un référent interne.
- [ ] Période de double saisie (ancien outil + Ekenge Pilote) de 2 à 4 semaines pour la trésorerie.
- [ ] Application mobile : compilation `production`, identifiant définitif, publication interne (Play Store en test interne ou APK diffusé par l'administrateur).

## 6. Exploitation

### Sauvegarde et restauration
- **Quoi** : la base MySQL **et** le dossier `erp/storage/app` (pièces jointes + clé `.cle`).
  Sans la clé, la double authentification de tous les utilisateurs devra être refaite.
- **Restaurer** : réimporter la base dans le LWS Panel, remettre `storage/app`, ouvrir l'adresse de déploiement.

### Mise à jour et retour arrière
- Chaque mise à jour passe par les tests automatiques. En cas de problème : republier le commit précédent
  (`git revert` puis envoi sur `main`), ou réinstaller le paquet précédent sans toucher à `.env` ni à `storage`.
- Les migrations ajoutent des colonnes ou des index sans en supprimer : un retour arrière de code reste compatible.

### En cas d'incident de sécurité
1. Désactiver le compte concerné (déconnexion immédiate sur tous les appareils).
2. Changer `DEPLOY_TOKEN` et les mots de passe de la base et du FTP si un accès serveur est suspecté.
3. Consulter *Administration → Journal* pour retracer les actions.
4. Restaurer la dernière sauvegarde saine si des données ont été modifiées.

### Capacité
- Mesuré avec les données de démonstration : 45 pages, médiane 26 ms, 95 % sous 180 ms (PDF compris).
- L'hébergement mutualisé convient pour une PME (quelques dizaines d'utilisateurs). Au-delà, ou si les pages
  dépassent 1 s : passer les e-mails en file d'attente, activer un cache, puis envisager un VPS.
- Les e-mails partent pendant la requête (pas de file d'attente sur mutualisé) : si l'envoi devient lent,
  utiliser `QUEUE_CONNECTION=database` traité par la tâche planifiée.

## 7. Conformité et données personnelles
✅ Politique de confidentialité en place (web et mobile) : texte unique dans `backend/app/Support/Confidentialite.php`, page publique `/confidentialite`, acceptation obligatoire avant d'utiliser l'application, datée et tracée dans le journal ; une nouvelle version (constante `VERSION`) doit être acceptée à nouveau. **Le texte est à faire relire par un juriste avant l'ouverture** et à compléter avec l'adresse e-mail de contact (paramètres de l'entreprise).

L'application traite des données personnelles (clients, contacts, numéros WhatsApp, employés). À faire avec un juriste :
- vérifier les obligations du **Code du numérique de la RDC** (ordonnance-loi n° 23/010 de 2023) sur les données personnelles ;
- informer les employés et les clients de l'usage de leurs données (mention dans les devis et factures) ;
- définir une durée de conservation (ex. prospects inactifs depuis 3 ans) et qui peut exporter les données ;
- recueillir l'accord des personnes avant de leur envoyer des messages WhatsApp.

## 8. Performance (mesures du 17/11/2026)

### Méthode
- Base de test remplie comme après plusieurs années d'usage : 3 000 clients et prospects, 25 000 opérations de trésorerie,
  400 projets, 6 000 tâches, 4 000 courriers, 800 articles, 30 000 mouvements de stock, 40 000 lignes de journal.
- Temps serveur de chaque page web et de chaque adresse de l'API mobile, pour 4 profils (médiane de 3 essais).
- Ressenti dans un navigateur avec réseau simulé : **4G moyenne** (9 Mbit/s, processeur ÷2) et **3G rapide**
  (1,6 Mbit/s, 150 ms de latence, processeur ÷4, proche d'un téléphone d'entrée de gamme).

### Problèmes trouvés et corrigés
| Problème | Avant | Après |
|---|---|---|
| Formulaires avec des listes déroulantes de **tous** les clients (3 009) et articles (808) | Courrier 356 Ko, Trésorerie 216 Ko, Stock 216 Ko | 88 Ko, 83 Ko, 76 Ko : recherche au fil de la saisie (20 résultats) |
| Pipeline : toutes les opportunités affichées | 861 Ko, 1 064 cartes | 127 Ko : 25 par colonne + compteur |
| Rapprochement bancaire : toutes les écritures non pointées | 2,5 Mo | 109 Ko : 200 premières + total exact |
| Tableau de bord : tous les projets en cours et leurs dépenses | 204 Ko, 268 requêtes | 47 Ko, 61 requêtes : 8 projets prioritaires |
| Liste des prospects : comptage des relances sans index | 368 ms en base | 4 ms (index composés) |
| Liste des projets non paginée | 180 Ko | 50 Ko (30 par page) |
| Mes tâches (technicien très chargé) | 719 Ko | 56 Ko (40 par groupe) ; API 285 Ko → 17 Ko |
| API mobile « tableau de bord » | 38 Ko | 5 Ko |
| PDF | 940 Ko | 108 Ko |
| Logo de la page de connexion | 88 Ko | 9 Ko |
| Fichiers statiques (styles, script, polices) retéléchargés à chaque page, pages non compressées | ~180 Ko par page | Règles de cache (1 an, fichiers versionnés) et de compression dans `public/.htaccess` : ~10 Ko par page après la première visite |

### Résultats (base volumineuse, temps serveur)
- Pages web : médiane ~90 ms ; les plus lentes autour de 300 ms (tableau de bord de l'administrateur, charge par personne, rapports).
- API mobile : 20 à 320 ms ; ouverture de l'application = profil + tableau de bord + listes en parallèle, moins de 20 Ko au total.
- Ressenti en 3G rapide : premier affichage en ~1 s sur les pages lourdes (1,2 à 1,4 s avant). Avec le cache et la compression
  du serveur LWS, une page déjà visitée transfère ~10 Ko : compter **0,5 à 0,8 s** en 3G.
- Application mobile : 1,9 Mo de code compilé et 1,1 Mo de polices, installés avec l'application (aucun téléchargement à l'ouverture).

### Animation d'ouverture
- Mobile : 1,9 s minimum à chaque ouverture ; le tableau de bord se charge pendant ce temps, il n'y a donc pas d'attente supplémentaire
  sauf si le réseau est très rapide. Pour la raccourcir : `DUREE_MINIMALE` dans `mobile/src/Lancement.tsx`.
- Web : une seule fois par session de navigateur, jamais pendant la navigation entre les pages.

### À surveiller
- Le tableau de bord de la direction charge tous les projets en cours pour calculer les alertes : au-delà de ~500 projets actifs,
  mettre ce calcul en cache (10 minutes) ou le faire en tâche planifiée.
- Vérifier en production que LWS applique bien la compression (`Content-Encoding: gzip` dans les en-têtes d'une page).
