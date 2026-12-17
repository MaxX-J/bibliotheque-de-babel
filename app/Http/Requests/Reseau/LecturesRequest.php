<?php

namespace App\Http\Requests\Reseau;

use App\Http\Requests\RequeteApi;

/**
 * POST /lectures (B1) : une liste de 1 à 50 adresses. Chaque adresse est ensuite validée à
 * sa place par le contrôleur, sans empêcher les autres.
 */
class LecturesRequest extends RequeteApi
{
    public function rules(): array
    {
        return [
            // min et max sur un tableau comptent ses éléments : de 1 à 50 adresses par appel.
            'adresses' => ['required', 'array', 'list', 'min:1', 'max:50'],
            'adresses.*' => ['string'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'adresses.*' => 'Il faut une liste de 1 à 50 adresses.',
            'adresses.*.string' => 'Chaque adresse doit être une chaîne de caractères.',
        ];
    }
}
