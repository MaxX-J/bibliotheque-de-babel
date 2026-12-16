<?php

namespace App\Http\Requests\App;

use App\Exceptions\ErreurApi;
use App\Http\Requests\RequeteApi;

/**
 * PATCH /app/moi (M9) : seuls les champs envoyés changent ; l'email et le mot de passe
 * demandent le mot de passe actuel.
 */
class ModifierCompteRequest extends RequeteApi
{
    use MessagesDuCompte;

    // Appelée AVANT les règles : un corps sans aucun champ à modifier est refusé tout de suite.
    protected function prepareForValidation(): void
    {
        if (! $this->hasAny(['pseudo', 'email', 'mot_de_passe'])) {
            throw ErreurApi::une('ERR_INVALID_PARAMETER', null, 'Aucun champ à modifier : pseudo, email ou mot_de_passe.', 422);
        }
    }

    public function rules(): array
    {
        return [
            'pseudo' => ['sometimes', 'filled', 'string', 'min:1', 'max:30'],
            'email' => ['sometimes', 'filled', 'string', 'email', 'max:255'],
            'mot_de_passe' => ['sometimes', 'filled', 'string', 'min:8'],
            // required_with : obligatoire dès que l'email ou le mot de passe est envoyé.
            'mot_de_passe_actuel' => ['required_with:email,mot_de_passe', 'string'],
        ];
    }
}
