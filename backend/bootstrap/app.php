<?php

use App\Http\Middleware\CompteActif;
use App\Http\Middleware\DeconnexionInactivite;
use App\Http\Middleware\Droit;
use App\Http\Middleware\EnTetesSecurite;
use App\Http\Middleware\EspaceClient;
use App\Http\Middleware\ExigeConfidentialite;
use App\Http\Middleware\ExigeDeuxFacteurs;
use App\Http\Middleware\Idempotence;
use App\Http\Middleware\Personnel;
use App\Support\AlerteErreur;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias(['droit' => Droit::class, 'deux_facteurs' => ExigeDeuxFacteurs::class, 'compte_actif' => CompteActif::class, 'confidentialite' => ExigeConfidentialite::class, 'idempotence' => Idempotence::class, 'inactivite' => DeconnexionInactivite::class, 'personnel' => Personnel::class, 'espace_client' => EspaceClient::class]);
        $middleware->redirectGuestsTo(fn (Request $r) => $r->is('espace-client', 'espace-client/*') ? '/espace-client/connexion' : '/connexion');
        $middleware->append(EnTetesSecurite::class);
        // L'hébergeur termine le HTTPS devant l'application : on se fie à ses en-têtes pour reconnaître une connexion sécurisée
        $middleware->trustProxies(at: '*');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
        // Erreur grave en production : e-mail aux administrateurs (une fois par heure au plus pour la même erreur)
        $exceptions->report(fn (Throwable $e) => AlerteErreur::signaler($e));
    })->create();
