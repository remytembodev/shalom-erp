<?php

namespace App\Console\Commands;

use App\Support\Sauvegarde;
use Illuminate\Console\Command;

/** Crée une sauvegarde : php artisan erp:sauvegarde (base seule) ou --complete (base + pièces jointes + clé). */
class Sauvegarder extends Command
{
    protected $signature = 'erp:sauvegarde {--complete : inclure les pièces jointes et la clé de chiffrement}';

    protected $description = 'Sauvegarde la base (et les pièces jointes avec --complete) dans storage/app/private/sauvegardes';

    public function handle(): int
    {
        $nom = Sauvegarde::creer((bool) $this->option('complete'));
        $this->info("Sauvegarde créée : $nom");

        return self::SUCCESS;
    }
}
