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
            'contenu' => ['required', 'string', 'max:2000'],
            'est_publique' => ['required', 'boolean:strict'],
        ];
    }
}
