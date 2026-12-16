<?php

namespace App\Http\Requests\App;

use App\Http\Requests\RequeteApi;

/**
 * POST /app/signalements (V17) : ouvert aux visiteurs.
 */
class CreerSignalementRequest extends RequeteApi
{
    public function rules(): array
    {
        return [
            'cible' => ['required', 'array'],
            // in: : la valeur doit faire partie de cette liste (on ne signale jamais une page).
            'cible.type' => ['required', 'string', 'in:annotation,collection,lien_court'],
            'cible.id' => ['required', 'string'],
            'motif' => ['required', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'cible.required' => 'La cible est obligatoire.',
            'cible.array' => 'La cible doit être un objet { type, id }.',
            'cible.type.required' => 'Le type de cible est obligatoire.',
            'cible.type.in' => 'Le type de cible doit être annotation, collection ou lien_court.',
            'cible.id.required' => 'L\'identifiant de la cible est obligatoire.',
            'cible.id.string' => 'L\'identifiant de la cible doit être une chaîne.',
            'motif.required' => 'Le motif est obligatoire.',
            'motif.string' => 'Le motif doit être une chaîne de caractères.',
            'motif.max' => 'Le motif fait au plus 500 caractères.',
        ];
    }
}
