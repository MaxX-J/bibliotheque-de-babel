<?php

namespace App\Policies;

use App\Models\Utilisateur;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;

/**
 * Le contenu d'un membre (marque-page, collection, annotation, lien court) n'est lu, modifié
 * ou supprimé par l'API privée que par son auteur.
 *
 * Un refus répond 404, avec le même message qu'un contenu qui n'existe pas : l'API ne révèle
 * pas qu'un autre membre possède cet identifiant.
 */
abstract class PolitiqueDuProprietaire
{
    /**
     * Le message de la 404, identique à celui d'un identifiant inconnu.
     */
    abstract protected function introuvable(): string;

    public function view(Utilisateur $membre, Model $contenu): Response
    {
        return $this->reserveAuProprietaire($membre, $contenu);
    }

    public function update(Utilisateur $membre, Model $contenu): Response
    {
        return $this->reserveAuProprietaire($membre, $contenu);
    }

    public function delete(Utilisateur $membre, Model $contenu): Response
    {
        return $this->reserveAuProprietaire($membre, $contenu);
    }

    private function reserveAuProprietaire(Utilisateur $membre, Model $contenu): Response
    {
        return $contenu->getAttribute('utilisateur_id') === $membre->id
            ? Response::allow()
            : Response::denyAsNotFound($this->introuvable());
    }
}
