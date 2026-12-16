<?php

namespace App\Policies;

/**
 * Droits sur un objet App\Models\MarquePage : réservé à son auteur, voir PolitiqueDuProprietaire.
 * Laravel trouve cette Policy tout seul, par son nom.
 */
// Laravel trouve cette Policy tout seul grâce au nom (découverte automatique) :
// App\Models\MarquePage -> App\Policies\MarquePagePolicy. Gate::authorize('delete', $marquePage) l'appelle.
// Toute la logique est dans PolitiqueDuProprietaire : ici, seulement le message de la 404.
class MarquePagePolicy extends PolitiqueDuProprietaire
{
    protected function introuvable(): string
    {
        return 'Ce marque-page n\'existe pas.';
    }
}
