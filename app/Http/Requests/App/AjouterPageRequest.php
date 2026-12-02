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
            'position' => ['sometimes', 'integer:strict', 'min:1'],
        ];
    }
}
