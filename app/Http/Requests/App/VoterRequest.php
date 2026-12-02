<?php

namespace App\Http\Requests\App;

use App\Bibliotheque\PageDesignee;
use App\Http\Requests\RequeteApi;

/**
 * PUT /app/pages/{adresse}/vote (M7). L'adresse de l'URL est validée en premier (F5) : une
 * adresse mal écrite est refusée telle quelle, avant de lire le corps.
 */
class VoterRequest extends RequeteApi
{
    private PageDesignee $page;

    protected function prepareForValidation(): void
    {
        $this->page = PageDesignee::depuis((string) $this->route('adresse'), $this->query('bibliotheque'));
    }

    public function page(): PageDesignee
    {
        return $this->page;
    }

    public function rules(): array
    {
        return ['valeur' => ['required', 'integer:strict', 'in:1,-1']];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['valeur' => 'La valeur du vote doit être 1 (pour) ou -1 (contre).'];
    }
}
