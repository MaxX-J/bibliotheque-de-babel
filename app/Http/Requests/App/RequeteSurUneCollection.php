<?php

namespace App\Http\Requests\App;

use App\Http\Requests\RequeteApi;
use App\Models\Collection;
use Illuminate\Auth\Access\Response;
use Illuminate\Support\Facades\Gate;

/**
 * Une requête qui modifie la collection {id} : celle d'un autre membre répond 404
 * (CollectionPolicy), avant toute validation du corps.
 */
abstract class RequeteSurUneCollection extends RequeteApi
{
    use MessagesDesCollections;

    private ?Collection $collection = null;

    public function collection(): Collection
    {
        return $this->collection ??= Collection::trouverOuEchouer($this->route('id'), 'Cette collection n\'existe pas.');
    }

    public function authorize(): Response
    {
        return Gate::inspect('update', $this->collection());
    }
}
