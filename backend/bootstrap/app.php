<?php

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
        $middleware->alias(['droit' => \App\Http\Middleware\Droit::class, 'deux_facteurs' => \App\Http\Middleware\ExigeDeuxFacteurs::class]);
        $middleware->redirectGuestsTo('/connexion');
        $middleware->append(\App\Http\Middleware\EnTetesSecurite::class);
        // L'hébergeur termine le HTTPS devant l'application : on se fie à ses en-têtes pour reconnaître une connexion sécurisée
        $middleware->trustProxies(at: '*');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
