<?php

namespace App\Http\Resources;

use App\Models\Collection;
use App\Models\CollectionPage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Une collection publique vue par le public et par le réseau (schémas ResumeCollection et
 * Collection). Les pages marquées par un texte banni appliqué sont retirées, les autres
 * gardent leur position ; l'auteur n'est pas publié.
 *
 * Dans une liste, charger withCount('pagesMontrees') ; en détail, charger
 * pagesMontrees.adresse.bibliotheque : les pages sont alors ajoutées.
 *
 * @mixin Collection
 */
class CollectionPubliqueResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $pagesChargees = $this->relationLoaded('pagesMontrees');

        return [
            'id' => (string) $this->id,
            'nom' => $this->nom,
            'description' => $this->description ?? '',
            'nombre_pages' => $pagesChargees ? $this->pagesMontrees->count() : (int) $this->pages_montrees_count,
            'maj_le' => $this->maj_le->toIso8601String(),
            'pages' => $this->when($pagesChargees, fn () => $this->pagesMontrees->map(fn (CollectionPage $page) => [
                'position' => $page->position,
                'bibliotheque' => $page->adresse->bibliotheque->identifiant,
                'adresse' => $page->adresse->ecriture(),
            ])->all()),
        ];
    }
}
