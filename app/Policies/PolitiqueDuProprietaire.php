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
// Une Policy regroupe les règles d'accès à un modèle : une méthode par action
// (view, update, delete). Laravel passe le membre connecté en 1er argument.
// Classe abstraite : la même règle (« seul le propriétaire ») pour les 4 sortes de contenu.
abstract class PolitiqueDuProprietaire
{
    /**
     * Le message de la 404, identique à celui d'un identifiant inconnu.
     */
    // Chaque Policy fille donne son message (méthode abstraite = obligatoire).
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
        // Le contenu est-il au membre connecté ? Comparaison stricte (===) des deux entiers.
        return $contenu->getAttribute('utilisateur_id') === $membre->id
            // allow() : accès accordé.
            // denyAsNotFound() : accès refusé AVEC le statut 404. Pour un intrus, le contenu d'un autre
            // membre est donc impossible à distinguer d'un id inexistant (on ne révèle pas qu'il existe).
            ? Response::allow()
            : Response::denyAsNotFound($this->introuvable());
    }
}
