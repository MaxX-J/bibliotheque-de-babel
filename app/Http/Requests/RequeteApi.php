<?php

namespace App\Http\Requests;

use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Base des FormRequest de l'API.
 *
 * Une règle qui échoue lève une ValidationException, que App\Exceptions\RenduDesErreurs
 * traduit au format du contrat : une erreur ERR_INVALID_PARAMETER par champ, avec le message
 * français donné par messages().
 *
 * Par défaut, tout appelant arrivé jusqu'ici peut envoyer la requête : l'authentification est
 * faite avant, par le middleware de la route. Une requête qui vise le contenu d'un membre
 * redéfinit authorize() et passe par sa Policy.
 */
// Une FormRequest est une requête qui se valide toute seule : il suffit de la mettre
// en paramètre d'une méthode de contrôleur. Laravel appelle alors, dans l'ordre :
// prepareForValidation(), authorize() (refus -> 403, ou 404 avec denyAsNotFound),
// rules() (échec -> 422), passedValidation(). Le contrôleur ne s'exécute que si tout passe.
// Les erreurs sortent au format du contrat grâce à App\Exceptions\RenduDesErreurs.
abstract class RequeteApi extends FormRequest
{
    // Par défaut tout le monde peut envoyer la requête : les routes protégées le sont
    // déjà par auth:sanctum. Les requêtes sur un contenu précis redéfinissent authorize().
    public function authorize(): bool|Response
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    // Chaque requête fille DOIT écrire ses règles de validation.
    abstract public function rules(): array;
}
