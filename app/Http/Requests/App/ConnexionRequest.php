<?php

namespace App\Http\Requests\App;

use App\Http\Requests\RequeteApi;

/**
 * POST /app/auth/connexion (M1).
 */
class ConnexionRequest extends RequeteApi
{
    use MessagesDuCompte;

    public function rules(): array
    {
        return [
            'email' => ['required', 'string'],
            'mot_de_passe' => ['required', 'string'],
        ];
    }
}
