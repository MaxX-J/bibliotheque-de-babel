<?php

namespace App\Policies;

/**
 * Droits sur un objet App\Models\LienCourt : réservé à son auteur, voir PolitiqueDuProprietaire.
 * Laravel trouve cette Policy tout seul, par son nom.
 */
// Laravel trouve cette Policy tout seul grâce au nom (découverte automatique) :
// App\Models\LienCourt -> App\Policies\LienCourtPolicy. Gate::authorize('delete', $lien) l'appelle.
// Toute la logique est dans PolitiqueDuProprietaire : ici, seulement le message de la 404.
class LienCourtPolicy extends PolitiqueDuProprietaire
{
    protected function introuvable(): string
    {
        return 'Ce lien n\'existe pas.';
    }
}
