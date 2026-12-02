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
abstract class RequeteApi extends FormRequest
{
    public function authorize(): bool|Response
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    abstract public function rules(): array;
}
