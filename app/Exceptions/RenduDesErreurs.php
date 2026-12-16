<?php

namespace App\Exceptions;

use Babel\Moteur\Erreur\ErreurMoteur;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Traduit les exceptions en réponses au format du contrat : { "erreurs": [ { code, champ, message } ] }.
 *
 * Seules les routes de l'API sont concernées. Une CleInvalide du moteur n'est pas traduite :
 * c'est une erreur d'installation, elle remonte en 500.
 */
// Traduit les exceptions de Laravel au format d'erreur du contrat. Appelée une fois
// dans bootstrap/app.php (withExceptions). Chaque render() ne s'applique qu'à l'API :
// ailleurs (back-office) on renvoie null, et Laravel garde son rendu habituel.
class RenduDesErreurs
{
    public static function enregistrer(Exceptions $exceptions): void
    {
        // Sur /api/*, toujours du JSON, jamais une page d'erreur HTML.
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => self::estApi($request) || $request->expectsJson());

        // Une adresse refusée par le moteur : 404 si elle est hors limites, 422 si mal écrite.
        $exceptions->render(function (ErreurMoteur $e, Request $request) {
            if (! self::estApi($request)) {
                return null;
            }

            return ErreurApi::depuisListe($e->versTableau())->render();
        });

        // Une FormRequest a échoué : une erreur ERR_INVALID_PARAMETER par champ, en 422.
        // $e->errors() donne [champ => [messages…]] ; on garde le premier message de chaque champ.
        $exceptions->render(function (ValidationException $e, Request $request) {
            if (! self::estApi($request)) {
                return null;
            }

            $erreurs = [];
            foreach ($e->errors() as $champ => $messages) {
                $erreurs[] = ['code' => 'ERR_INVALID_PARAMETER', 'champ' => $champ, 'message' => $messages[0]];
            }

            return (new ErreurApi($erreurs, 422))->render();
        });

        // auth:sanctum n'a pas trouvé de jeton valide : 401.
        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if (! self::estApi($request)) {
                return null;
            }

            return ErreurApi::une('ERR_UNAUTHENTICATED', null, 'Connexion requise : jeton absent ou invalide.', 401)->render();
        });

        // Limite de débit dépassée (throttle) : 429, avec Retry-After en secondes.
        $exceptions->render(function (ThrottleRequestsException $e, Request $request) {
            if (! self::estApi($request)) {
                return null;
            }

            $secondes = max(1, (int) ($e->getHeaders()['Retry-After'] ?? 60));

            return ErreurApi::une(
                'ERR_TOO_MANY_REQUESTS',
                null,
                "Trop de requêtes, réessayez dans {$secondes} secondes.",
                429,
                ['Retry-After' => $secondes],
            )->render();
        });

        // Une route qui existe, mais pas avec cette méthode HTTP (DELETE au lieu de GET…).
        $exceptions->render(function (MethodNotAllowedHttpException $e, Request $request) {
            if (! self::estApi($request)) {
                return null;
            }

            return ErreurApi::une('ERR_NOT_FOUND', null, 'Cette route n\'accepte pas cette méthode.', 405, $e->getHeaders())->render();
        });

        // Un refus d'une Policy (Response::denyAsNotFound) : le contenu d'un autre membre répond
        // comme un identifiant inconnu, avec le message de la Policy.
        $exceptions->render(function (HttpException $e, Request $request) {
            if (! self::estApi($request) || ! $e->getPrevious() instanceof AuthorizationException) {
                return null;
            }

            return ErreurApi::introuvable('id', $e->getMessage())->render();
        });

        // Couvre aussi ModelNotFoundException, que Laravel convertit en NotFoundHttpException.
        // Une URL qui ne correspond à aucune route.
        $exceptions->render(function (NotFoundHttpException $e, Request $request) {
            if (! self::estApi($request)) {
                return null;
            }

            return ErreurApi::introuvable()->render();
        });
    }

    private static function estApi(Request $request): bool
    {
        return $request->is('api/*');
    }
}
