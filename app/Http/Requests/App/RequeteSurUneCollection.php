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
// La partie commune des requêtes qui modifient UNE collection : la trouver et vérifier
// qu'elle appartient au membre. Les classes filles n'écrivent que leurs règles.
abstract class RequeteSurUneCollection extends RequeteApi
{
    use MessagesDesCollections;

    private ?Collection $collection = null;

    public function collection(): Collection
    {
        // 404 si l'id n'existe pas ; gardée pour le contrôleur ($request->collection()).
        return $this->collection ??= Collection::trouverOuEchouer($this->route('id'), 'Cette collection n\'existe pas.');
    }

    public function authorize(): Response
    {
        // CollectionPolicy::update : 404 si la collection est à un autre membre.
        return Gate::inspect('update', $this->collection());
    }
}
