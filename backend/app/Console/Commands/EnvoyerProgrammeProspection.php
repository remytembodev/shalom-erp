<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\Prospection;
use App\Support\Push;
use Illuminate\Console\Command;

/**
 * Rappel du matin du programme de prospection : chaque commercial qui a un programme reçoit une notification
 * avec ses actions du jour et du lendemain (le détail est aussi dans le récapitulatif par e-mail).
 */
class EnvoyerProgrammeProspection extends Command
{
    protected $signature = 'erp:prospection {--apercu : affiche les rappels sans les envoyer}';

    protected $description = 'Rappelle à chaque commercial son programme de prospection du jour et du lendemain';

    public function handle(): int
    {
        $envoyes = 0;
        foreach (User::where('actif', true)->get() as $u) {
            if (! $u->peut('prospects', 'w') || ! ($r = Prospection::rappel($u))) {
                continue;
            }
            $lignes = [...array_map(fn ($l) => "Aujourd'hui : $l", $r['aujourdhui']), ...array_map(fn ($l) => "Demain : $l", $r['demain'])];
            if ($r['retard']) {
                $lignes[] = pluriel($r['retard'], 'action(s) en retard').' à reporter ou à marquer faite(s)';
            }
            if ($this->option('apercu')) {
                $this->line("== {$u->email} — {$r['titre']}");
                foreach ($lignes as $l) {
                    $this->line("   - $l");
                }

                continue;
            }
            // Sur le téléphone, seulement les nombres (rien de confidentiel sur l'écran verrouillé)
            $mobile = 'Prospection : '.self::compte($r['aujourdhui'], "aujourd'hui").', '.self::compte($r['demain'], 'demain')
                .($r['retard'] ? ', '.$r['retard'].' en retard' : '');
            if (Push::envoyer($u, $r['titre'], implode("\n", $lignes) ?: 'Ouvrez votre programme.', '/prospection', $mobile)) {
                $envoyes++;
            }
        }
        $this->info(pluriel($envoyes, 'rappel(s) envoyé(s)').'.');

        return self::SUCCESS;
    }

    private static function compte(array $lignes, string $quand): string
    {
        return count($lignes) ? pluriel(count($lignes), 'action(s)')." $quand" : "rien $quand";
    }
}
