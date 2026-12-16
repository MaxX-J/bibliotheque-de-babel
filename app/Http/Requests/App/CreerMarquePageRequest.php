<?php

namespace App\Http\Requests\App;

use App\Http\Requests\RequeteApi;

/**
 * POST /app/moi/marque-pages (M2).
 */
class CreerMarquePageRequest extends RequeteApi
{
    use MessagesDesMarquePages;

    public function rules(): array
    {
        return [
            'adresse' => ['required', 'string'],
            // nullable : absent ou null = notre bibliothèque. L'adresse elle-même est validée
            // ensuite par PageDesignee (règles du contrat, erreurs précises par champ).
            'bibliotheque' => ['nullable', 'string'],
            'titre' => ['nullable', 'string', 'max:100'],
        ];
    }
}
