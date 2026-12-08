<?php

namespace App\Console\Commands;

use App\Models\ActionProspection;
use App\Models\Relance;
use App\Models\User;
use App\Support\Push;
use Illuminate\Console\Command;

/**
 * Second rappel, l'après-midi : ce qui devait être fait aujourd'hui et ne l'est pas encore (relances, actions du
 * programme de prospection). Seulement en notification, et seulement s'il reste quelque chose.
 */
class RappelerApresMidi extends Command
{
    protected $signature = 'erp:rappel-apres-midi';

    protected $description = 'Notifie les relances et actions de prospection du jour pas encore faites';

    public function handle(): int
    {
        $envoyes = 0;
        foreach (User::where('actif', true)->where('notifications_push', true)->get() as $u) {
            if (! $u->peut('prospects', 'w')) {
                continue;
            }
            $relances = Relance::where('user_id', $u->id)->where('fait', false)->whereDate('echeance', today()->toDateString())->count();
            $actions = ActionProspection::where('user_id', $u->id)->where('statut', 'Prévue')->whereDate('date', today()->toDateString())->count();
            if (! $relances && ! $actions) {
                continue;
            }
            $quoi = implode(' et ', array_filter([
                $relances ? pluriel($relances, 'relance(s)') : null,
                $actions ? pluriel($actions, 'action(s) de prospection') : null,
            ]));
            $texte = "Pas encore fait aujourd'hui : $quoi";
            // Une relance s'ouvre depuis la liste des notifications ; le programme, depuis son écran
            if (Push::envoyer($u, "Rappel : $quoi à faire aujourd'hui", $texte, $actions && ! $relances ? '/prospection' : '/', $texte)) {
                $envoyes++;
            }
        }
        $this->info(pluriel($envoyes, 'rappel(s) envoyé(s)').'.');

        return self::SUCCESS;
    }
}
