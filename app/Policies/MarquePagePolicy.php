<?php

namespace App\Policies;

/**
 * Droits sur un objet App\Models\MarquePage : réservé à son auteur, voir PolitiqueDuProprietaire.
 * Laravel trouve cette Policy tout seul, par son nom.
 */
class MarquePagePolicy extends PolitiqueDuProprietaire
{
    protected function introuvable(): string
    {
        return 'Ce marque-page n\'existe pas.';
    }
}
