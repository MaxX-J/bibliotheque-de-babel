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
class AnnotationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $lecteur = Lecteur::depuis($request);

        return [
            'id' => (string) $this->id,
            'bibliotheque' => $this->adresse->bibliotheque->identifiant,
            'adresse' => $this->adresse->ecriture(),
            'contenu' => $this->contenu,
            'est_publique' => $this->est_publique,
            'masquee' => $this->masque_le !== null || $this->adresse->texte_banni_id !== null,
            // Vrai pour une adresse importée qui désigne encore l'ancienne bibliothèque (M12).
            'a_convertir' => $this->a_convertir,
            'auteur' => ['pseudo' => $this->utilisateur->pseudo],
            'est_a_moi' => $lecteur !== null && $this->utilisateur_id === $lecteur->id,
            'cree_le' => $this->cree_le->toIso8601String(),
            'maj_le' => $this->maj_le->toIso8601String(),
        ];
    }
}
