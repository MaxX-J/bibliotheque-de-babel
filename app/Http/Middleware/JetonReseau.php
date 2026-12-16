<?php

namespace App\Http\Middleware;

use App\Exceptions\ErreurApi;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Exige le jeton réseau dans Authorization: Bearer <jeton>.
 *
 * Comparaison en temps constant (hash_equals). Jeton absent, mal formé ou faux : la même
 * réponse 401, sans dire lequel. Sans jeton configuré, la route reste fermée.
 */
class JetonReseau
{
    public function handle(Request $request, Closure $next): Response
    {
        // Le jeton partagé par les bibliothèques du réseau, lu dans .env (BABEL_JETON_RESEAU).
        $attendu = config('bibliotheque.jeton_reseau');
        // bearerToken() lit l'en-tête « Authorization: Bearer <jeton> ».
        $recu = $request->bearerToken();

        // hash_equals compare en temps constant : le temps de réponse ne révèle pas combien
        // de caractères du jeton sont justes (attaque temporelle). Un simple === le révélerait.
        if (! is_string($attendu) || $attendu === '' || ! is_string($recu) || ! hash_equals($attendu, $recu)) {
            throw ErreurApi::une(
                'ERR_INVALID_NETWORK_TOKEN',
                null,
                'Cette route est réservée aux bibliothèques du réseau.',
                401,
                // En-tête standard d'une 401 : il indique la méthode d'authentification attendue.
                ['WWW-Authenticate' => 'Bearer'],
            );
        }

        return $next($request);
    }
}
