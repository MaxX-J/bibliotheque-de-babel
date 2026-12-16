<?php

namespace App\Http\Resources;

use App\Models\Vote;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Un vote du membre dans son historique (GET /app/moi/votes). Relation à charger :
 * adresse.bibliotheque.
 *
 * @mixin Vote
 */
class VoteResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'bibliotheque' => $this->adresse->bibliotheque->identifiant,
            'adresse' => $this->adresse->ecriture(),
            // 1 ou -1 (entier grâce au cast du modèle Vote).
            'valeur' => $this->valeur,
            'cree_le' => $this->cree_le->toIso8601String(),
        ];
    }
}
