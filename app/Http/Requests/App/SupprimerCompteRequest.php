<?php

namespace App\Http\Requests\App;

use App\Http\Requests\RequeteApi;

/**
 * DELETE /app/moi (M10) : le mot de passe confirme la suppression.
 */
class SupprimerCompteRequest extends RequeteApi
{
    use MessagesDuCompte;

    public function rules(): array
    {
        // Le mot de passe est redemandé : il est vérifié dans CompteController::supprimer.
        return ['mot_de_passe' => ['required', 'string']];
    }
}
