<?php

namespace App\Http\Resources;

use App\Http\Requetes\Lecteur;
use App\Models\Annotation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Une annotation (schéma Annotation). De l'auteur, on ne montre que le pseudo ; est_a_moi
 * dépend du membre qui lit. Relations à charger : adresse.bibliotheque et utilisateur.
 *
 * @mixin Annotation
 */
// Une API Resource transforme un modèle Eloquent en JSON du contrat. C'est elle qui
// choisit les champs : rien ne sort par accident (ni l'email de l'auteur, ni son id).
// $this->contenu lit directement l'attribut du modèle enveloppé.
class AnnotationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        // Le membre qui lit (ou null) : sert à calculer est_a_moi.
        $lecteur = Lecteur::depuis($request);

        return [
            // Le contrat veut les identifiants en texte.
            'id' => (string) $this->id,
            'bibliotheque' => $this->adresse->bibliotheque->identifiant,
            'adresse' => $this->adresse->ecriture(),
            'contenu' => $this->contenu,
            'est_publique' => $this->est_publique,
            // Masquée par un modérateur, ou sur une page qui contient un texte banni appliqué.
            'masquee' => $this->masque_le !== null || $this->adresse->texte_banni_id !== null,
            // Vrai pour une adresse importée qui désigne encore l'ancienne bibliothèque (M12).
            'a_convertir' => $this->a_convertir,
            // De l'auteur, seulement le pseudo.
            'auteur' => ['pseudo' => $this->utilisateur->pseudo],
            'est_a_moi' => $lecteur !== null && $this->utilisateur_id === $lecteur->id,
            // cree_le est un objet date (cast du modèle) : on l'écrit au format ISO 8601.
            'cree_le' => $this->cree_le->toIso8601String(),
            'maj_le' => $this->maj_le->toIso8601String(),
        ];
    }
}
