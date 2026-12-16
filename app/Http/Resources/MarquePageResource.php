<?php

namespace App\Http\Resources;

use App\Models\MarquePage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Un marque-page (schéma MarquePage). Relation à charger : adresse.bibliotheque.
 *
 * @mixin MarquePage
 */
class MarquePageResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'bibliotheque' => $this->adresse->bibliotheque->identifiant,
            'adresse' => $this->adresse->ecriture(),
            'titre' => $this->titre,
            // Vrai pour une adresse importée qui désigne encore l'ancienne bibliothèque (M12).
            'a_convertir' => $this->a_convertir,
            'cree_le' => $this->cree_le->toIso8601String(),
        ];
    }
}
