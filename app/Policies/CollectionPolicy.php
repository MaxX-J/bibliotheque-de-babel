<?php

namespace App\Policies;

/**
 * Droits sur un objet App\Models\Collection : réservé à son auteur, voir PolitiqueDuProprietaire.
 * Laravel trouve cette Policy tout seul, par son nom.
 */
class CollectionPolicy extends PolitiqueDuProprietaire
{
    protected function introuvable(): string
    {
        return 'Cette collection n\'existe pas.';
    }
}
