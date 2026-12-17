<?php

use App\Exceptions\RenduDesErreurs;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

/*
| Le point de départ de l'application : public/index.php charge ce fichier à chaque requête.
| On y déclare les fichiers de routes, les middlewares globaux et le rendu des erreurs.
*/
return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        // Les pages HTML (ici, seulement la page d'accueil par défaut).
        web: __DIR__.'/../routes/web.php',
        // L'API JSON : porte réseau et porte application.
        api: __DIR__.'/../routes/api.php',
        // Les commandes et le planificateur (scheduler).
        commands: __DIR__.'/../routes/console.php',
        // /up répond 200 si l'application démarre : utile pour surveiller le serveur.
        health: '/up',
        // Toutes les routes de routes/api.php commencent par /api/v1 (versionnement de l'API).
        apiPrefix: 'api/v1',
    )
    // Le front Angular s'authentifie par jeton : la route d'autorisation des canaux privés
    // passe sous /api avec Sanctum (/api/broadcasting/auth, déjà couverte par le CORS api/*).
    ->withBroadcasting(
        __DIR__.'/../routes/channels.php',
        ['prefix' => 'api', 'middleware' => ['api', 'auth:sanctum']],
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Sur l'API, un visiteur non connecté reçoit une 401 JSON, jamais une redirection.
        // Ailleurs (back-office Filament), il est renvoyé vers la page de connexion.
        $middleware->redirectGuestsTo(fn (Request $request) => $request->is('api/*') ? null : '/admin/login');

        // Sur l'API, on ne retire jamais d'espaces : une adresse se refuse, ne se corrige pas
        // (règle 7 du contrat), et une page fait exactement 3 200 caractères, espaces de bord
        // comprises. Ailleurs (back-office), on protège au moins ces champs.
        $middleware->trimStrings(except: [
            fn (Request $request) => $request->is('api/*'),
            'texte',
            'passage',
            'mot_de_passe',
            'mot_de_passe_actuel',
        ]);

        // Sur l'API, une chaîne vide reste une chaîne vide : un texte vide doit donner
        // ERR_EMPTY_QUERY, et une description vide se renvoie "".
        $middleware->convertEmptyStringsToNull(except: [
            fn (Request $request) => $request->is('api/*'),
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Toutes les erreurs de l'API sortent au format du contrat : { "erreurs": [ … ] }.
        RenduDesErreurs::enregistrer($exceptions);
    })->create();
