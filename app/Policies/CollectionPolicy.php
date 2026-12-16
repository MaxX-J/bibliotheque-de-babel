<?php

namespace App\Policies;

/**
 * Droits sur un objet App\Models\Collection : réservé à son auteur, voir PolitiqueDuProprietaire.
 * Laravel trouve cette Policy tout seul, par son nom.
 */
// Laravel trouve cette Policy tout seul grâce au nom (découverte automatique) :
// App\Models\Collection -> App\Policies\CollectionPolicy. Gate::authorize('delete', $collection) l'appelle.
// Toute la logique est dans PolitiqueDuProprietaire : ici, seulement le message de la 404.
class CollectionPolicy extends PolitiqueDuProprietaire
{
    protected function introuvable(): string
    {
        return 'Cette collection n\'existe pas.';
    }
}
