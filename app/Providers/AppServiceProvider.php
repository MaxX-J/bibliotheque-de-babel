<?php

namespace App\Providers;

use App\Bibliotheque\Reglages;
use App\Models\Utilisateur;
use Illuminate\Auth\Events\Login;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/**
 * Le fournisseur de services de l'application : il configure Laravel au démarrage,
 * avant que la requête n'arrive aux routes.
 */
class AppServiceProvider extends ServiceProvider
{
    /**
     * Déclarer des services dans le conteneur. Rien à déclarer ici : les classes de l'app
     * sont construites automatiquement par injection de dépendances, et le moteur est
     * déclaré en singleton par son propre paquet.
     */
    public function register(): void
    {
        //
    }

    /**
     * Configurer l'application une fois tous les services chargés.
     */
    public function boot(): void
    {
        // Le contrat décrit les objets nus : pas d'enveloppe { "data": … } autour des Resources.
        JsonResource::withoutWrapping();

        // En développement et en test, une relation chargée en boucle sans with() lève une
        // exception au lieu de lancer une requête SQL par ligne (N+1).
        Model::preventLazyLoading(! $this->app->isProduction());

        // Le back-office (A1 à A11) est réservé aux administrateurs dont le compte est actif.
        Gate::define('administrer', fn (Utilisateur $utilisateur): bool => $utilisateur->estAdmin() && ! $utilisateur->estSuspendu());

        // Une connexion au back-office (session web) compte comme une connexion d'API :
        // derniere_connexion_le alimente les « membres actifs » des statistiques (A11).
        Event::listen(Login::class, function (Login $connexion) {
            if ($connexion->user instanceof Utilisateur) {
                $connexion->user->forceFill(['derniere_connexion_le' => now()])->save();
            }
        });

        // Les limites de débit, utilisées dans routes/api.php par throttle:reseau,
        // throttle:application et throttle:comptes. ->by($request->ip()) : un compteur par
        // adresse IP. Au-delà de la limite, Laravel répond 429 avec l'en-tête Retry-After.
        //
        // Porte réseau et actions sans compte (A10). La réponse 429 au format du contrat
        // est produite par App\Exceptions\RenduDesErreurs. Le quota est réglable par
        // l'administrateur dans le back-office (Reglages).
        RateLimiter::for('reseau', fn (Request $request) => Limit::perMinute(Reglages::quotaParMinute())
            ->by($request->ip()));

        // Lecture par l'application web : plus large, un lecteur tourne les pages vite.
        RateLimiter::for('application', fn (Request $request) => Limit::perMinute(config('bibliotheque.quota_application_par_minute'))
            ->by($request->ip()));

        // Inscription et connexion : contre les essais de mots de passe en rafale.
        RateLimiter::for('comptes', fn (Request $request) => Limit::perMinute(10)->by($request->ip()));

        // Sous Windows, PHP ne connaît aucune autorité de certification tant que php.ini ne
        // lui en donne pas (curl.cainfo) : les appels HTTPS vers l'annuaire et les pairs
        // échouent. BABEL_CERTIFICATS désigne alors un fichier PEM des autorités de Windows
        // (scripts/exporter-certificats-windows.ps1). La vérification HTTPS reste entière.
        $certificats = config('bibliotheque.certificats');
        if (is_string($certificats) && $certificats !== '') {
            $chemin = preg_match('#\A([a-zA-Z]:)?[\\\\/]#', $certificats) === 1 ? $certificats : base_path($certificats);
            Http::globalOptions(['verify' => $chemin]);
        }
    }
}
