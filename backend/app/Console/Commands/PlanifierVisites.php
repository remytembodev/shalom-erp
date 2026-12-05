<?php

namespace App\Console\Commands;

use App\Support\Maintenance;
use Illuminate\Console\Command;

/** Crée chaque matin les visites préventives des contrats de maintenance qui tombent dans la semaine. */
class PlanifierVisites extends Command
{
    protected $signature = 'erp:visites {--jours=7 : Horizon en jours}';

    protected $description = 'Crée les visites préventives des contrats de maintenance à venir et prévient les techniciens';

    public function handle(): int
    {
        $n = Maintenance::genererVisites((int) $this->option('jours'));
        $this->info(pluriel($n, 'visite(s) préventive(s) créée(s).'));

        return self::SUCCESS;
    }
}
