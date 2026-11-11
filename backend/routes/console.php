<?php

use Illuminate\Support\Facades\Schedule;

// Récapitulatif quotidien par e-mail, chaque matin à 7 h (heure de l'application, APP_TIMEZONE)
Schedule::command('erp:rappels')->dailyAt('07:00');

// Nettoyage des jetons mobiles expirés
Schedule::command('sanctum:prune-expired --hours=24')->daily();
