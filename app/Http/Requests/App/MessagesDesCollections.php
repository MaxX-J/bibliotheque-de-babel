<?php

namespace App\Http\Requests\App;

// Un trait : ces messages en français servent à plusieurs FormRequest (toutes les requêtes sur les collections).
// La clé « champ.règle » désigne le message affiché quand cette règle échoue sur ce champ.
trait MessagesDesCollections
{
    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'nom.required' => 'Le nom est obligatoire.',
            'nom.filled' => 'Le nom ne peut pas être vide.',
            'nom.string' => 'Le nom doit être une chaîne de caractères.',
            'nom.max' => 'Le nom fait au plus 100 caractères.',
            'description.string' => 'La description doit être une chaîne de caractères.',
            'description.max' => 'La description fait au plus 1 000 caractères.',
            'est_publique.boolean' => 'est_publique doit valoir true ou false.',
            'adresse.required' => 'L\'adresse est obligatoire.',
            'adresse.string' => 'L\'adresse doit être une chaîne de caractères.',
            'bibliotheque.string' => 'La bibliothèque doit être un identifiant.',
            'position.integer' => 'La position doit être un entier.',
            'position.min' => 'La position commence à 1.',
            'pages.present' => 'La liste des pages est obligatoire.',
            'pages.array' => 'Les pages doivent être une liste.',
            'pages.list' => 'Les pages doivent être une liste.',
            'pages.*.array' => 'Chaque page doit être un objet { bibliotheque, adresse }.',
            'pages.*.adresse.required' => 'Chaque page doit avoir une adresse.',
            'pages.*.adresse.string' => 'L\'adresse doit être une chaîne de caractères.',
            'pages.*.bibliotheque.string' => 'La bibliothèque doit être un identifiant.',
        ];
    }
}
