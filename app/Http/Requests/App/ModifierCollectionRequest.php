<?php

namespace App\Http\Requests\App;

use App\Exceptions\ErreurApi;

/**
 * PATCH /app/moi/collections/{id} : seuls les champs envoyés changent.
 */
class ModifierCollectionRequest extends RequeteSurUneCollection
{
    public function rules(): array
    {
        return [
            'nom' => ['sometimes', 'filled', 'string', 'max:100'],
            'description' => ['sometimes', 'string', 'max:1000'],
            'est_publique' => ['sometimes', 'boolean:strict'],
        ];
    }

    // Un PATCH sans aucun champ à changer est refusé (422).
    protected function passedValidation(): void
    {
        if (! $this->hasAny(['nom', 'description', 'est_publique'])) {
            throw ErreurApi::une('ERR_INVALID_PARAMETER', null, 'Aucun champ à modifier : nom, description ou est_publique.', 422);
        }
    }
}
