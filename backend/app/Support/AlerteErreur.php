<?php

namespace App\Support;

use App\Mail\MessageErp;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Prévient les administrateurs par e-mail d'une erreur grave du serveur, en production seulement,
 * une fois par heure au plus pour la même erreur. Les erreurs « normales » (404, 403, formulaire invalide)
 * ne passent pas ici : Laravel ne les signale pas.
 */
class AlerteErreur
{
    /** Prévient l'administrateur par e-mail d'une erreur serveur en production, une seule fois par heure pour la même erreur. */
    public static function signaler(Throwable $e): void
    {
        if (! app()->environment('production')) {
            return;
        }
        try {
            $cle = 'alerte-erreur:'.sha1(get_class($e).$e->getMessage().$e->getFile().$e->getLine());
            if (! Cache::add($cle, true, now()->addHour())) {
                return; // déjà signalée dans l'heure
            }
            $requete = app()->runningInConsole() ? 'tâche planifiée ou commande' : request()->method().' '.request()->path();
            $message = new MessageErp('Erreur sur le serveur',
                "Une erreur s'est produite sur ".Erp::APPLICATION.' le '.now()->format('d/m/Y à H:i').'. Le détail complet est dans storage/logs.',
                ['Détail' => ['Où : '.$requete, 'Erreur : '.class_basename($e).' — '.mb_strimwidth($e->getMessage(), 0, 300, '…'),
                    'Fichier : '.str_replace(base_path().'/', '', $e->getFile()).', ligne '.$e->getLine()]],
                Notifier::url('/admin/journal'), 'Ouvrir l\'administration');
            foreach (Notifier::profils(['admin']) as $admin) {
                Notifier::envoyer($admin->email, $message);
            }
        } catch (Throwable) {
            // Ne jamais provoquer une seconde erreur en signalant la première
        }
    }
}
