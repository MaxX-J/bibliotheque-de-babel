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
        // ?: throw : si le réglage vaut false, on lève l'erreur 403 du contrat
        // (ERR_REGISTRATION_CLOSED) au lieu de la 403 générique de Laravel.
        return Reglages::inscriptionsOuvertes()
            ?: throw ErreurApi::une('ERR_REGISTRATION_CLOSED', null, 'Les inscriptions sont fermées.', 403);
    }

    public function rules(): array
    {
        return [
            'pseudo' => ['required', 'string', 'min:1', 'max:30'],
            'email' => ['required', 'string', 'email', 'max:255'],
            // min:8 sur une chaîne = 8 caractères au moins.
            'mot_de_passe' => ['required', 'string', 'min:8'],
        ];
    }
}
