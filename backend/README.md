# Serveur Ekenge Pilote (Laravel)

Ce dossier contient le serveur de l'ERP : l'interface web (Blade) et l'API de l'application mobile (Sanctum).

Pour démarrer :
```bash
composer install
cp .env.example .env && php artisan key:generate
php artisan migrate
php artisan db:seed --class=DemoSeeder   # données fictives, jamais sur la base réelle
php artisan serve
```

La documentation se trouve à la racine du dépôt :
- [`../README.md`](../README.md) : installation complète, comptes de démonstration, double authentification ;
- [`../docs/ARCHITECTURE.md`](../docs/ARCHITECTURE.md) : carte du code (routes, middleware, droits, domaines, tâches planifiées, configuration, tests) ;
- [`../CONTRIBUTING.md`](../CONTRIBUTING.md) : conventions, règles de sécurité, gestes courants ;
- [`../DEPLOIEMENT.md`](../DEPLOIEMENT.md) : mise en ligne sur LWS.

Tests : `php artisan test --compact` · style : `vendor/bin/pint --dirty`.
