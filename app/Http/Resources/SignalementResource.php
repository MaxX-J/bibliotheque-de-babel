<?php

namespace App\Http\Resources;

use App\Models\LienCourt;
use App\Models\Signalement;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Un signalement vu par son auteur (schéma Signalement). Un lien court est désigné par son
 * slug, les autres contenus par leur identifiant.
 *
 * @mixin Signalement
 */
class SignalementResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        // match (true) : la première condition vraie gagne. Un signalement vise une seule
        // chose : une annotation, une collection ou un lien court.
        $cible = match (true) {
            $this->annotation_id !== null => ['type' => 'annotation', 'id' => (string) $this->annotation_id],
            $this->collection_id !== null => ['type' => 'collection', 'id' => (string) $this->collection_id],
            // Un lien court est désigné par son slug (ce que voit l'utilisateur), pas par son id.
            default => ['type' => 'lien_court', 'id' => LienCourt::query()->whereKey($this->lien_court_id)->value('slug')],
        };

        return [
            'id' => (string) $this->id,
            'cible' => $cible,
            'motif' => $this->motif,
            'statut' => $this->statut,
            'cree_le' => $this->cree_le->toIso8601String(),
        ];
    }
}
