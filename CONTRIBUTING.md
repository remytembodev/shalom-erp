# Guide de maintenance — Ekenge Pilote

Ce guide s'adresse à l'équipe qui reprend le code. Il décrit l'organisation, les règles à suivre et les gestes courants.
Lire aussi : `README.md` (démarrage), `docs/ARCHITECTURE.md` (carte détaillée du code serveur), `DEPLOIEMENT.md` (mise en ligne), `docs/charte-interface.md` (interface),
`docs/AUDIT-PRODUCTION.md` (état de la sécurité et de la production).

## 1. Architecture

```
backend/   Laravel 13 (PHP 8.3) : interface web (Blade) + API de l'application mobile (Sanctum)
mobile/    Expo / React Native (TypeScript) : application Android et iOS
docs/      charte d'interface, logo, audit de production
scripts/   construction du paquet d'installation manuelle LWS
.github/   tests + mise en ligne automatique (deploiement.yml), contrôles qualité (qualite.yml)
```

### Serveur (`backend/app`)

| Dossier | Rôle |
|---|---|
| `Http/Controllers/*` | Pages web. Les règles métier partagées avec l'API sont des méthodes **statiques publiques** (ex. `CourrierController::enregistrer`, `DemandeController::decaisser`) appelées aussi par les contrôleurs `Api/`. |
| `Http/Controllers/Api/*` | API mobile : renvoie du JSON, réutilise les méthodes statiques ci-dessus. Ne pas dupliquer une règle métier entre web et API. |
| `Http/Middleware` | `Droit` (`droit:module,w`), `ExigeDeuxFacteurs`, `CompteActif`, `EnTetesSecurite`, `Idempotence`… (liste complète : `docs/ARCHITECTURE.md` § 2). |
| `Models` | Modèles Eloquent ; les règles de visibilité y vivent (`visiblePar`, `modifiablePar`, `Tiers::visibles`, `Courrier::visibles`). |
| `Support` | Services métier : `Permissions` (matrice des droits), `Stock` (coût moyen pondéré), `Caisse`, `Vente`, `Notifications`, `Notifier` (e-mail + WhatsApp), `Erp` (paramètres, journal). |
| `Console/Commands` | `erp:rappels`, `erp:rappel-apres-midi`, `erp:prospection`, `erp:visites`, `erp:sauvegarde` (voir `docs/ARCHITECTURE.md` § 6). |

### Droits : principe du moindre privilège
- Toute la matrice est dans `app/Support/Permissions.php` (`MODULES`, `DEFAUTS`). L'administrateur peut la modifier
  dans *Administration → Droits* ; ses choix sont stockés dans la table `permissions`.
- Trois niveaux de contrôle, **tous obligatoires** pour une nouvelle fonctionnalité :
  1. la route : middleware `droit:module` (lecture) ou `droit:module,w` (écriture) ;
  2. l'objet : `visiblePar($user)` / `modifiablePar($user)` dans le contrôleur (`abort_unless(..., 403)`) ;
  3. l'affichage : `@if ($u->peut('module'))` dans la vue, `peut('module')` dans le mobile.
  Masquer un bouton ne protège rien : seuls 1 et 2 protègent.
- Une tâche reste accessible à son responsable même sans le module Projets (`Tache::visiblePar`).

### Mobile (`mobile/`)
- `App.tsx` : navigation (onglets + pile d'écrans), chargement du tableau de bord et du profil.
- `src/api.ts` : appels au serveur, session (jeton dans SecureStore), file des saisies hors ligne **par compte et par serveur**.
- `src/ui.tsx` : composants et couleurs de la charte (`C`, `Bouton`, `Champ`, `Choix`, `Onglets`, `Segment`…). Ne pas styler à la main ce qu'un composant fait déjà.
- `src/ecrans/*` : un fichier par domaine (Prospects, Courrier, Stock, Tâche…).

## 2. Conventions

- **Langue** : le code, les noms et les messages sont en français (domaine métier local). Garder cette cohérence.
- **Style PHP** : Laravel Pint. `composer lint` corrige, `composer lint:check` vérifie (bloquant en intégration continue).
- **TypeScript** : `strict`. `npm run verifier` dans `mobile/` (bloquant en intégration continue).
- **Validation** : toujours `$r->validate([...])` et n'utiliser que le tableau validé pour créer ou modifier (les modèles
  ont `$guarded = []` : ne **jamais** passer `$r->all()` à `create()` ou `update()`).
- **Messages à l'utilisateur** : courts, sans détail technique ni explication de la logique interne (voir l'audit).
- **Traçabilité** : toute action sensible (argent, droits, utilisateurs, stock) appelle `Erp::journal(...)`.
- **Interface** : suivre `docs/charte-interface.md` (un seul bouton orange par écran, composants communs).
- **Base de données** : toujours une **nouvelle** migration, jamais la modification d'une migration déjà en production.
  Indexer toute nouvelle colonne `*_id`. Tester sur MySQL (`DB_ENGINE=InnoDB`) avant de publier.

## 3. Tests

```bash
cd backend && php artisan test                     # SQLite en mémoire
DB_CONNECTION=mysql DB_DATABASE=erp_test php artisan test   # comme la production
cd mobile && npm run verifier && npm run lint && npm test   # types, règles, tests
```
- Tests de fonctionnalités dans `backend/tests/Feature` : chaque fonctionnalité a un test qui vérifie **aussi les refus**
  (403 pour un profil non autorisé). C'est la protection principale contre les régressions de sécurité.
- `TestCase` réinitialise la matrice des droits (`Permissions::oublier()`).
- Mobile : tests Jest dans `mobile/src/__tests__` (file hors ligne isolée par compte, reprise après panne, formatage).
- Analyse statique PHP : `backend/phpstan.neon` (Larastan, niveau 5), lancée par GitHub Actions ; à rendre bloquante après une première ligne de base.

## 4. Gestes courants

**Ajouter un module avec des droits**
1. `Permissions::MODULES` + une valeur dans `DEFAUTS` pour chaque profil (par défaut : `aucun`).
2. Routes sous `Route::middleware('droit:nouveau_module')`, contrôles `visiblePar` dans les contrôleurs.
3. Menu web (`layouts/app.blade.php`) et mobile (`App.tsx`, `Accueil.tsx`) conditionnés par `peut(...)`.
4. Tests : accès autorisé, refus pour les autres profils.

**Modifier la politique de confidentialité** : changer le texte dans `app/Support/Confidentialite.php` **et** la constante `VERSION` (et `DATE`) ; chacun devra l'accepter à nouveau, sur le web comme sur le mobile.

**Ajouter un profil** : `User::ROLES` + une entrée dans `Permissions::DEFAUTS` (tout à `aucun`, puis ouvrir au strict nécessaire) + un compte dans `DemoSeeder` + un test.

**Ajouter un écran mobile** : type dans `nav.ts` (`Ecran`), titre dans `TITRES_ECRAN` (`App.tsx`), rendu dans la chaîne `contenu`, appel d'API via `api.get/post` ou `envoyerOuDifferer` (saisie possible hors ligne). Les saisies passent par `envoyerOuDifferer`, qui leur donne une clé d'unicité (en-tête `Idempotency-Key`) : un renvoi après coupure n'est jamais enregistré deux fois (middleware `Idempotence`, table `requetes_traitees`).

**Publier**
- Branches : le travail se fait sur `developpement` (jamais directement sur `main`). Pour mettre en ligne, ouvrir une demande de fusion `developpement` → `main` sur GitHub : les contrôles de qualité s'y lancent, et la fusion déclenche la mise en ligne.
- Automatique : un envoi sur `main` lance les tests MySQL puis la mise en ligne (si les secrets FTP sont configurés).
- Manuel : `scripts/construire-paquet-lws.sh` produit `erp-lws.zip` à partir du dernier commit (voir `DEPLOIEMENT.md`).
- Application mobile : `eas build -p android --profile test` (APK de test) ou `--profile production`.

## 5. Règles de sécurité à ne pas casser
- Pas de secret dans git : `.env` est ignoré ; `.env.production.example` ne contient que des modèles.
- Pas de `{!! !!}` dans une vue avec une donnée saisie par un utilisateur.
- Script en ligne dans une vue : toujours `<script @nonce>` (sinon le navigateur le bloque) ; pas d'attribut `onclick=` / `onchange=` : utiliser un attribut `data-…` géré dans `public/js/app.js`.
- Mots de passe : toujours `Password::defaults()` (règle unique définie dans `AppServiceProvider`).
- Pas de `DB::raw` / `whereRaw` avec une variable non liée (`?`).
- Fichiers joints : disque privé (`storage/app/private`), servis uniquement par un contrôleur qui vérifie les droits.
- Messages de connexion identiques que le compte existe ou non (`App\Support\Connexion`).
