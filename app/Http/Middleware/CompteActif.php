<?php

namespace App\Http\Middleware;

use App\Exceptions\ErreurApi;
use App\Models\Utilisateur;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Un compte suspendu (A2) ne peut plus rien faire, même avec un jeton ouvert avant la suspension.
 */
class CompteActif
{
    // Un middleware reçoit la requête et $next, la suite de la chaîne (autres middlewares
    // puis contrôleur). Ne pas appeler $next, c'est arrêter la requête ici.
    public function handle(Request $request, Closure $next): Response
    {
        // Ce middleware passe APRÈS auth:sanctum : le membre est déjà chargé depuis son jeton.
        $utilisateur = $request->user();

        if ($utilisateur instanceof Utilisateur && $utilisateur->estSuspendu()) {
            // 403 : le jeton est valide (on sait qui c'est) mais le compte n'a plus le droit d'agir.
            throw ErreurApi::compteSuspendu();
        }

        // Compte actif : on laisse passer vers le contrôleur.
        return $next($request);
    }
}
