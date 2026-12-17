<?php

namespace App\Http\Requests\App;

/**
 * POST /app/moi/collections/{id}/pages (M5) : à la fin, ou insérée à une position.
 */
class AjouterPageRequest extends RequeteSurUneCollection
{
    public function rules(): array
    {
        return [
            'adresse' => ['required', 'string'],
            'bibliotheque' => ['nullable', 'string'],
            // sometimes : la règle ne s'applique que si le champ est envoyé.
            // integer:strict : un vrai nombre JSON (2), pas la chaîne "2".
            'position' => ['sometimes', 'integer:strict', 'min:1'],
        ];
    }
}
