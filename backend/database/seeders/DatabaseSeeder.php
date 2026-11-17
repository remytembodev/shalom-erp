<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/** Données de démarrage : référentiels, puis la démonstration (jamais en production). */
class DatabaseSeeder extends Seeder
{
    /**
     * php artisan migrate:fresh --seed : charge les données de démonstration sur un poste de développement.
     * Refusé en production, où le premier compte se crée par la page /installation.
     */
    public function run(): void
    {
        if (app()->environment('production')) {
            $this->command?->error('Données de démonstration refusées en production. Créez le premier compte par la page /installation.');

            return;
        }
        $this->call(DemoSeeder::class);
    }
}
