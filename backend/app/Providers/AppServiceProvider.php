<?php

namespace App\Providers;

use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

/** Configuration au démarrage de l'application. */
class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // En production, tous les liens générés sont en HTTPS
        if ($this->app->environment('production')) {
            URL::forceScheme('https');
        }

        //
    }
}
