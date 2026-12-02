<?php

namespace App\Providers;

use App\Bibliotheque\Reglages;
use App\Models\Utilisateur;
use Illuminate\Auth\Events\Login;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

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
        // Une connexion au back-office (session web) compte comme une connexion d'API :
        // derniere_connexion_le alimente les « membres actifs » des statistiques (A11).
        Event::listen(Login::class, function (Login $connexion) {
            if ($connexion->user instanceof Utilisateur) {
                $connexion->user->forceFill(['derniere_connexion_le' => now()])->save();
            }
        });

        // Porte réseau et actions sans compte (A10). La réponse 429 au format du contrat
        // est produite par App\Exceptions\RenduDesErreurs.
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
