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
| S1 | Pas de sauvegarde automatique **testée** de la base MySQL et des pièces jointes | Élevée | Sauvegardes quotidiennes LWS (base + `storage/app`) **et** une copie hebdomadaire hors LWS (export téléchargé ou stockage externe chiffré). Faire un essai de restauration avant l'ouverture, puis chaque trimestre. |
| S2 | Le jeton de déploiement passe dans l'adresse (`?jeton=`) pour la tâche planifiée : il apparaît dans les journaux du serveur | Moyenne | Jeton long (40 caractères ou plus), changé tous les 6 mois et dès qu'une personne quitte l'équipe. Si la tâche planifiée LWS accepte une commande, appeler `php artisan erp:rappels` au lieu de l'adresse. |
| S3 | Mot de passe : 8 caractères minimum, sans autre exigence | Moyenne | Passer à 10 caractères minimum (`Password::min(10)->letters()->numbers()`), encourager les phrases de passe. |
| S4 | Pas de « mot de passe oublié » | Faible (sécurité) / moyenne (support) | Réinitialisation par l'administrateur (actuelle) suffit au début ; ajouter un lien par e-mail une fois l'envoi d'e-mails configuré. |
| S5 | La CSP autorise les scripts en ligne (`'unsafe-inline'`) | Moyenne | Déplacer les scripts en ligne restants dans `public/js` puis retirer `'unsafe-inline'` (ou utiliser un *nonce*). |
| S6 | Les saisies hors ligne sont stockées en clair sur le téléphone (AsyncStorage) | Faible à moyenne | Chiffrer la file avec une clé gardée dans SecureStore ; imposer un code de verrouillage sur les téléphones de l'entreprise. |
| S7 | 2FA facultative pour Commercial, Chef de projet, Technicien, Secrétariat | Moyenne | L'imposer à tous au bout de 1 à 2 mois d'utilisation (une ligne : `DeuxFacteurs::OBLIGATOIRE`). |
| S8 | Modèles en `$guarded = []` (36) | Faible aujourd'hui | Les contrôleurs n'utilisent que des données validées. Pour une équipe plus large, passer progressivement en `$fillable`. |
| S9 | Aucune alerte en cas d'attaque ou d'erreur | Moyenne | Surveillance de disponibilité (UptimeRobot, gratuit) ; envoi des erreurs critiques par e-mail (canal de journal `mail`/`slack`) ou un service comme Sentry. |
| S10 | Un seul environnement (production) | Moyenne | Un sous-domaine de préproduction (ex. `test.shalomekenge.com`) avec une base séparée pour valider chaque version. |
| S11 | Pas de test d'intrusion externe | Moyenne | Faire passer un scan automatique (OWASP ZAP, gratuit) sur la préproduction, puis un audit externe annuel si le budget le permet. |
| S12 | Dépendances mobiles : 3 alertes modérées dans les outils de construction Expo | Faible | Passer à la prochaine version majeure d'Expo lors de la prochaine compilation de l'application. |

## 4. Maintenabilité

### Points forts
- Organisation claire (contrôleurs, modèles, services `Support/`), règles métier partagées entre web et API.
- Droits centralisés (`Permissions`), tests de fonctionnalités incluant les refus, intégration continue
  (tests MySQL + style + failles de dépendances + types TypeScript).
- Documentation : README, DEPLOIEMENT, CHANGELOG, charte d'interface, guide de maintenance, cet audit.

### Dettes à résorber (par ordre de priorité)
1. **Analyse statique PHP** : ajouter Larastan (niveau 5 au départ) pour détecter les erreurs de types avant l'exécution.
2. **Tests mobiles** : aucun test automatique ; commencer par `api.ts` (file hors ligne) avec Jest, puis un parcours
   de bout en bout (Maestro ou Detox) sur les écrans critiques (connexion, dépense, tâche).
3. **Typage mobile** : 93 `any`. Typer les réponses de l'API (un fichier `types.ts` partagé par les écrans).
4. **Logique dans les vues** : quelques vues font des requêtes (`layouts/app`, `projets/show`) ; les déplacer dans les
   contrôleurs ou des *view composers*.
5. **Gros contrôleurs** (`CourrierController`, `TresorerieController`, `MobileController` > 300 lignes) : extraire les
   règles métier dans des classes `Support/` ou des *actions* dédiées.
6. **ESLint** pour le mobile (`npx expo lint`).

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
L'application traite des données personnelles (clients, contacts, numéros WhatsApp, employés). À faire avec un juriste :
- vérifier les obligations du **Code du numérique de la RDC** (ordonnance-loi n° 23/010 de 2023) sur les données personnelles ;
- informer les employés et les clients de l'usage de leurs données (mention dans les devis et factures) ;
- définir une durée de conservation (ex. prospects inactifs depuis 3 ans) et qui peut exporter les données ;
- recueillir l'accord des personnes avant de leur envoyer des messages WhatsApp.
