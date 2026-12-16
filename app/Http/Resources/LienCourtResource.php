<?php

namespace App\Http\Resources;

use App\Models\Adresse;
use App\Models\LienCourt;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Un lien court vu par son auteur (schéma LienCourt), avec ses visites. Relation à charger
 * pour un lien vers une page ou un livre : adresse.bibliotheque.
 *
 * @mixin LienCourt
 */
class LienCourtResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'slug' => $this->slug,
            // Un lien vise soit une collection, soit une adresse (page ou livre).
            'cible' => $this->collection_id !== null
                ? ['type' => 'collection', 'id' => (string) $this->collection_id]
                : self::cibleAdresse($this->adresse),
            'passage' => $this->passage,
            'visites' => $this->visites,
            'expire_le' => $this->expire_le?->toIso8601String(),
            'cree_le' => $this->cree_le->toIso8601String(),
        ];
    }

    /**
     * La cible d'un lien vers une page ou un livre, partagée avec la résolution du lien.
     *
     * @return array{type: string, bibliotheque: string, adresse: string, niveau: string}
     */
    // static : réutilisée par LienCourtController::show sans créer de Resource.
    public static function cibleAdresse(Adresse $adresse): array
    {
        return [
            'type' => 'adresse',
            'bibliotheque' => $adresse->bibliotheque->identifiant,
            'adresse' => $adresse->ecriture(),
            // « page » ou « livre », pour que le front sache quoi ouvrir.
            'niveau' => $adresse->valeur()->niveau(),
        ];
    }
}
