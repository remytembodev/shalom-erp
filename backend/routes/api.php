<?php

use App\Http\Controllers\Api\MobileController as M;
use Illuminate\Support\Facades\Route;

Route::post('/connexion', [M::class, 'connexion'])->middleware('throttle:10,1');

// Hébergement mutualisé sans terminal : mise à jour de la base et tâches planifiées déclenchées par une adresse protégée
Route::match(['get', 'post'], '/deploiement', [\App\Http\Controllers\DeploiementController::class, 'installer']);
Route::match(['get', 'post'], '/planificateur', [\App\Http\Controllers\DeploiementController::class, 'planificateur']);

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/deconnexion', [M::class, 'deconnexion']);
    Route::get('/moi', [M::class, 'moi']);
    Route::get('/tableau-de-bord', [M::class, 'tableauDeBord']);
    Route::get('/reference', [M::class, 'reference']);
    Route::get('/calendrier', [M::class, 'calendrier']);
    Route::get('/recherche', [M::class, 'recherche']);

    Route::middleware('droit:prospects')->group(function () {
        Route::get('/prospects', [M::class, 'prospects']);
        Route::get('/prospects/{tiers}', [M::class, 'prospect']);
        Route::middleware('droit:prospects,w')->group(function () {
            Route::post('/prospects', [M::class, 'creerProspect']);
            Route::post('/prospects/{tiers}/interactions', [M::class, 'interaction']);
            Route::post('/prospects/{tiers}/relances', [M::class, 'relance']);
            Route::post('/relances/{relance}/fait', [M::class, 'relanceFaite']);
        });
    });

    Route::middleware('droit:demandes')->group(function () {
        Route::get('/demandes', [M::class, 'demandes']);
        Route::post('/demandes', [M::class, 'creerDemande']);
        Route::post('/demandes/{demande}/decision', [M::class, 'deciderDemande'])->middleware('droit:valider');
    });

    Route::middleware('droit:projets')->group(function () {
        Route::get('/projets', [M::class, 'projets']);
        Route::get('/projets/{projet}', [M::class, 'projet']);
        Route::post('/taches/{tache}', [M::class, 'majTache']);
        Route::get('/taches/{tache}', [M::class, 'tache']);
        Route::post('/taches/{tache}/commentaires', [M::class, 'commenterTache']);
        Route::post('/taches/{tache}/temps', [M::class, 'tempsTache']);
        Route::get('/charge', [M::class, 'charge']);
    });
});
