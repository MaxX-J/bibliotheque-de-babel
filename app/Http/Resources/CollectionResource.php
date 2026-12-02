<?php

namespace App\Http\Resources;

use App\Models\Collection;
use App\Models\CollectionPage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Une collection vue par son auteur (schémas MaCollection et MaCollectionDetail) : il voit
 * tout, y compris ce que le public ne voit pas (masquee, a_convertir).
 *
 * Dans une liste, charger withCount('pages') ; en détail, charger pages.adresse.bibliotheque :
 * les pages sont alors ajoutées.
 *
 * @mixin Collection
 */
class CollectionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $pagesChargees = $this->relationLoaded('pages');

        return [
            'id' => (string) $this->id,
            'nom' => $this->nom,
            'description' => $this->description ?? '',
            'est_publique' => $this->est_publique,
            'masquee' => $this->masque_le !== null,
            'nombre_pages' => $pagesChargees ? $this->pages->count() : (int) $this->pages_count,
            'cree_le' => $this->cree_le->toIso8601String(),
            'maj_le' => $this->maj_le->toIso8601String(),
            'pages' => $this->when($pagesChargees, fn () => $this->pages->map(fn (CollectionPage $page) => [
                'position' => $page->position,
                'bibliotheque' => $page->adresse->bibliotheque->identifiant,
                'adresse' => $page->adresse->ecriture(),
                'masquee' => $page->adresse->texte_banni_id !== null,
                'a_convertir' => $page->a_convertir,
            ])->all()),
        ];
    }
}
