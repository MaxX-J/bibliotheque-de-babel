<?php

namespace App\Http\Requests\App;

use App\Bibliotheque\Reglages;
use App\Exceptions\ErreurApi;
use App\Http\Requests\RequeteApi;

/**
 * POST /app/auth/inscription (V19). Inscriptions fermées : 403, avant même de lire le corps.
 */
class InscriptionRequest extends RequeteApi
{
    use MessagesDuCompte;

    public function authorize(): bool
    {
        return Reglages::inscriptionsOuvertes()
            ?: throw ErreurApi::une('ERR_REGISTRATION_CLOSED', null, 'Les inscriptions sont fermées.', 403);
    }

    public function rules(): array
    {
        return [
            'pseudo' => ['required', 'string', 'min:1', 'max:30'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'mot_de_passe' => ['required', 'string', 'min:8'],
        ];
    }
}
