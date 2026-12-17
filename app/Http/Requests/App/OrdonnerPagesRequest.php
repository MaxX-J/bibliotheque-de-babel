<?php

namespace App\Http\Requests\App;

/**
 * PUT /app/moi/collections/{id}/pages (M5) : la liste complète, dans le nouvel ordre.
 */
class OrdonnerPagesRequest extends RequeteSurUneCollection
{
    public function rules(): array
    {
        return [
            // list : un tableau JSON [ … ] (clés 0, 1, 2…), pas un objet. Une liste vide est permise.
            'pages' => ['present', 'array', 'list'],
            // pages.* : la règle s'applique à chaque élément de la liste.
            'pages.*' => ['array'],
            'pages.*.adresse' => ['required', 'string'],
            'pages.*.bibliotheque' => ['nullable', 'string'],
        ];
    }
}
