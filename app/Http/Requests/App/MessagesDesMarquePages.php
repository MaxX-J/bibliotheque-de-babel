<?php

namespace App\Http\Requests\App;

trait MessagesDesMarquePages
{
    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'adresse.required' => 'L\'adresse est obligatoire.',
            'adresse.string' => 'L\'adresse doit être une chaîne de caractères.',
            'bibliotheque.string' => 'La bibliothèque doit être un identifiant.',
            'titre.present' => 'Le titre est obligatoire (null pour le retirer).',
            'titre.string' => 'Le titre doit être une chaîne de caractères ou null.',
            'titre.max' => 'Le titre fait au plus 100 caractères.',
        ];
    }
}
