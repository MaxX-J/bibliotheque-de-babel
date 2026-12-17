<?php

namespace App\Http\Requests\App;

use App\Http\Requests\RequeteApi;

/**
 * POST /app/moi/collections (M4) : une collection vide, privée par défaut.
 */
class CreerCollectionRequest extends RequeteApi
{
    use MessagesDesCollections;

    public function rules(): array
    {
        return [
            'nom' => ['required', 'string', 'max:100'],
            'description' => ['sometimes', 'string', 'max:1000'],
            // Facultatif : sans ce champ, la collection est privée (valeur par défaut du contrôleur).
            'est_publique' => ['sometimes', 'boolean:strict'],
        ];
    }
}
