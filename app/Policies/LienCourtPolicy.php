<?php

namespace App\Policies;

/**
 * Droits sur un objet App\Models\LienCourt : réservé à son auteur, voir PolitiqueDuProprietaire.
 * Laravel trouve cette Policy tout seul, par son nom.
 */
class LienCourtPolicy extends PolitiqueDuProprietaire
{
    protected function introuvable(): string
    {
        return 'Ce lien n\'existe pas.';
    }
}
