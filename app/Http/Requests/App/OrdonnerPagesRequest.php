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
            'pages' => ['present', 'array', 'list'],
            'pages.*' => ['array'],
            'pages.*.adresse' => ['required', 'string'],
            'pages.*.bibliotheque' => ['nullable', 'string'],
        ];
    }
}
