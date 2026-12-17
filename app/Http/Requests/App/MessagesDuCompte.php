<?php

namespace App\Http\Requests\App;

/**
 * Les messages des champs d'un compte, communs à l'inscription, la connexion et le profil.
 */
// Un trait : ces messages en français servent à plusieurs FormRequest (inscription, connexion, modification et suppression du compte).
// La clé « champ.règle » désigne le message affiché quand cette règle échoue sur ce champ.
trait MessagesDuCompte
{
    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'pseudo.required' => 'Le pseudo est obligatoire.',
            'pseudo.string' => 'Le pseudo doit être une chaîne de caractères.',
            'pseudo.min' => 'Le pseudo ne peut pas être vide.',
            'pseudo.filled' => 'Le pseudo ne peut pas être vide.',
            'pseudo.max' => 'Le pseudo fait au plus 30 caractères.',
            'email.required' => 'L\'email est obligatoire.',
            'email.string' => 'L\'email doit être une chaîne de caractères.',
            'email.email' => 'L\'email n\'est pas valide.',
            'email.filled' => 'L\'email ne peut pas être vide.',
            'email.max' => 'L\'email fait au plus 255 caractères.',
            'mot_de_passe.required' => 'Le mot de passe est obligatoire.',
            'mot_de_passe.string' => 'Le mot de passe doit être une chaîne de caractères.',
            'mot_de_passe.filled' => 'Le mot de passe ne peut pas être vide.',
            'mot_de_passe.min' => 'Le mot de passe doit faire au moins 8 caractères.',
            'mot_de_passe_actuel.required_with' => 'Le mot de passe actuel est obligatoire pour changer l\'email ou le mot de passe.',
            'mot_de_passe_actuel.string' => 'Le mot de passe actuel doit être une chaîne de caractères.',
        ];
    }
}
