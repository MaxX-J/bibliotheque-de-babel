<?php

namespace App\Http\Requests\App;

use App\Http\Requests\RequeteApi;

/**
 * POST /app/auth/connexion (M1).
 */
class ConnexionRequest extends RequeteApi
{
    // Un trait : les messages d'erreur en français partagés par les requêtes du compte.
    use MessagesDuCompte;

    public function rules(): array
    {
        return [
            // Pas de règle « email » ici : un email mal écrit donne simplement « identifiants
            // incorrects » (401), sans en dire plus.
            'email' => ['required', 'string'],
            'mot_de_passe' => ['required', 'string'],
        ];
    }
}
