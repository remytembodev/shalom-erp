<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

// Visites préventives des contrats de maintenance de la semaine, créées avant le récapitulatif du matin
Schedule::command('erp:visites')->dailyAt('06:30');

// Récapitulatif quotidien par e-mail, chaque matin à 7 h (heure de l'application, APP_TIMEZONE)
Schedule::command('erp:rappels')->dailyAt('07:00');

// Programme de prospection du jour et du lendemain, en notification à chaque commercial
Schedule::command('erp:prospection')->dailyAt('07:00');

// Second rappel à 14 h : relances et actions du jour pas encore faites (notification seulement)
Schedule::command('erp:rappel-apres-midi')->dailyAt('14:00');

// Nettoyage des jetons mobiles expirés
Schedule::command('sanctum:prune-expired --hours=24')->daily();
// Clés d'unicité des saisies mobiles : 7 jours suffisent pour absorber les renvois
Schedule::call(fn () => DB::table('requetes_traitees')->where('created_at', '<', now()->subDays(7))->delete())->daily();

// Sauvegardes : la base chaque nuit, la base et les pièces jointes chaque dimanche
Schedule::command('erp:sauvegarde')->dailyAt('02:30');
Schedule::command('erp:sauvegarde --complete')->weeklyOn(0, '03:00');
