<?php

namespace App\Http\Ressources;

use App\Models\Collection;
use App\Models\CollectionPage;

/**
 * Une collection publique vue par le public et par le réseau (schémas ResumeCollection et
 * Collection). Les pages marquées par un texte banni appliqué sont retirées, les autres
 * gardent leur position ; l'auteur n'est pas publié.
 */
final class CollectionPubliqueRessource
{
    /**
     * La collection doit avoir chargé pages_montrees_count (withCount('pagesMontrees')).
     *
     * @return array{id: string, nom: string, description: string, nombre_pages: int, maj_le: string}
     */
    public static function resume(Collection $collection): array
    {
        return [
            'id' => (string) $collection->id,
            'nom' => $collection->nom,
            'description' => $collection->description ?? '',
            'nombre_pages' => (int) $collection->pages_montrees_count,
            'maj_le' => $collection->maj_le->toIso8601String(),
        ];
    }

    /**
     * Le résumé et les pages montrées, par position croissante.
     *
     * @return array<string, mixed>
     */
    public static function detail(Collection $collection): array
    {
        $pages = $collection->pagesMontrees()->with('adresse.bibliotheque')->get();
        $collection->pages_montrees_count = $pages->count();

        return self::resume($collection) + [
            'pages' => $pages->map(fn (CollectionPage $page) => [
                'position' => $page->position,
                'bibliotheque' => $page->adresse->bibliotheque->identifiant,
                'adresse' => $page->adresse->ecriture(),
            ])->all(),
        ];
    }
}
