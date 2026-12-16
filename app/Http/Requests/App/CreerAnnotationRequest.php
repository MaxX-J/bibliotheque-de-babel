<?php

namespace App\Http\Requests\App;

use App\Http\Requests\RequeteApi;

/**
 * POST /app/moi/annotations (M6).
 */
class CreerAnnotationRequest extends RequeteApi
{
    use MessagesDesAnnotations;

    public function rules(): array
    {
        return [
            'adresse' => ['required', 'string'],
            'bibliotheque' => ['nullable', 'string'],
            // max:2000 sur une chaîne = 2 000 caractères au plus.
            'contenu' => ['required', 'string', 'max:2000'],
            // boolean:strict : seulement true ou false en JSON, pas "1", "oui" ou 0.
            'est_publique' => ['required', 'boolean:strict'],
        ];
    }
}
