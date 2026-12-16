<?php

namespace App\Http\Requests\App;

// Un trait : ces messages en français servent à plusieurs FormRequest (créer et modifier une annotation).
// La clé « champ.règle » désigne le message affiché quand cette règle échoue sur ce champ.
trait MessagesDesAnnotations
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
            'contenu.required' => 'Le contenu est obligatoire.',
            'contenu.filled' => 'Le contenu ne peut pas être vide.',
            'contenu.string' => 'Le contenu doit être une chaîne de caractères.',
            'contenu.max' => 'Une annotation fait au plus 2 000 caractères.',
            'est_publique.required' => 'est_publique est obligatoire.',
            'est_publique.boolean' => 'est_publique doit valoir true ou false.',
        ];
    }
}
