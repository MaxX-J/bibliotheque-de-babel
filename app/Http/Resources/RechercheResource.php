<?php

namespace App\Http\Resources;

use App\Models\Recherche;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Une recherche de l'historique du membre (GET /app/moi/recherches).
 *
 * @mixin Recherche
 */
class RechercheResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'texte' => $this->texte,
            'mode' => $this->mode,
            // « locale » (chez nous) ou « reseau » (sur tout le réseau).
            'portee' => $this->portee,
            'cree_le' => $this->cree_le->toIso8601String(),
        ];
    }
}
