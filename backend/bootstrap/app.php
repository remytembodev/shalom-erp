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
        $middleware->redirectGuestsTo('/connexion');
        $middleware->append(EnTetesSecurite::class);
        // L'hébergeur termine le HTTPS devant l'application : on se fie à ses en-têtes pour reconnaître une connexion sécurisée.
        // Seuls l'IP du client, le port et le protocole sont repris du proxy. X-Forwarded-Prefix est ignoré, comme le
        // recommandent les avis Laravel du 9 décembre 2026 (GHSA-mgcq-m6gm-6rf9, GHSA-584h-q53v-xhgf, GHSA-ghf7-h74p-xxrm).
        // X-Forwarded-Host est aussi ignoré (mesure propre à l'application) : sinon un visiteur pourrait faire pointer
        // les redirections vers un autre site.
        $middleware->trustProxies(
            at: '*',
            headers: Request::HEADER_X_FORWARDED_FOR
                | Request::HEADER_X_FORWARDED_PORT
                | Request::HEADER_X_FORWARDED_PROTO,
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
        // Erreur grave en production : e-mail aux administrateurs (une fois par heure au plus pour la même erreur)
        $exceptions->report(fn (Throwable $e) => AlerteErreur::signaler($e));
    })->create();
