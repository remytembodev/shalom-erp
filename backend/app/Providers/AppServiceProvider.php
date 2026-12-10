<?php

namespace App\Providers;

use App\Support\Attributions;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

/** Configuration au démarrage de l'application. */
class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Jeton aléatoire propre à chaque page : seuls les scripts qui le portent sont exécutés (politique CSP)
        $this->app->scoped('csp-nonce', fn () => rtrim(strtr(base64_encode(random_bytes(18)), '+/', '-_'), '='));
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

        // Hors production, une relation chargée « à la demande » dans une boucle (requête N+1) est une erreur :
        // les tests la signalent au lieu de laisser une page ralentir sans bruit. En production, rien ne change.
        Model::preventLazyLoading(! $this->app->isProduction());

        // Règle unique des mots de passe : 10 caractères au moins, avec des lettres et des chiffres
        Password::defaults(fn () => Password::min(10)->letters()->numbers());

        // Chacun est prévenu (historique, e-mail, téléphone) quand quelque chose lui est confié ou le concerne
        Attributions::brancher();

        // Dans une vue : <script @nonce> … </script>
        Blade::directive('nonce', fn () => "<?php echo 'nonce=\"'.app('csp-nonce').'\"'; ?>");
    }
}
