<?php

namespace App\Http\Requests\App;

use App\Http\Requests\RequeteApi;

/**
 * POST /app/liens-courts (V11, V12) : ouvert aux visiteurs. La cible, le passage et la date
 * d'expiration sont ensuite vérifiés par le contrôleur, qui a besoin du moteur.
 */
class CreerLienCourtRequest extends RequeteApi
{
    public function rules(): array
    {
        return [
            'cible' => ['required', 'array'],
            // La notation pointée valide les champs d'un objet imbriqué : { "cible": { "type": … } }.
            'cible.type' => ['required', 'string', 'in:adresse,collection'],
            // required_if : l'adresse n'est obligatoire que si la cible est une adresse.
            'cible.adresse' => ['required_if:cible.type,adresse', 'string'],
            'cible.bibliotheque' => ['nullable', 'string'],
            'cible.id' => ['required_if:cible.type,collection', 'string'],
            'passage' => ['nullable', 'string', 'max:3200'],
            'expire_le' => ['nullable', 'string'],
        ];
    }

    /**
     * @return array<string, string>
     */
    // messages() remplace les messages anglais de Laravel par ceux de l'interface, en français.
    public function messages(): array
    {
        return [
            'cible.required' => 'La cible est obligatoire.',
            'cible.array' => 'La cible doit être un objet { type, … }.',
            'cible.type.required' => 'Le type de cible est obligatoire.',
            'cible.type.in' => 'Le type de cible doit être adresse ou collection.',
            'cible.adresse.required' => 'L\'adresse de la cible est obligatoire.',
            'cible.adresse.string' => 'L\'adresse doit être une chaîne de caractères.',
            'cible.bibliotheque.string' => 'La bibliothèque doit être un identifiant.',
            'cible.id.required' => 'L\'identifiant de la collection est obligatoire.',
            'cible.id.string' => 'L\'identifiant de la collection doit être une chaîne.',
            'passage.string' => 'Le passage doit être une chaîne de caractères ou null.',
            'passage.max' => 'Le passage fait au plus 3 200 caractères.',
            'expire_le.string' => 'expire_le doit être une date ISO 8601 ou null.',
        ];
    }
}
