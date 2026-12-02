<?php

namespace App\Http\Controllers\Reseau;

use App\Bibliotheque\Popularite;
use App\Exceptions\ErreurApi;
use App\Http\Controllers\Controller;
use App\Http\Requetes\Pagination;
use App\Http\Resources\CollectionPubliqueResource;
use App\Models\Adresse;
use App\Models\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Ce que nos membres ont publié, pour les autres bibliothèques (B3, B4).
 * Rien ne dit qui a publié, voté ou gardé une page.
 */
class DecouverteController extends Controller
{
    /**
     * GET /collections : les collections publiques et non masquées, de la plus récemment
     * modifiée à la plus ancienne.
     */
    public function collections(Request $request): JsonResponse
    {
        $pagination = Pagination::depuis($request);
        $requete = Collection::query()->visiblesDuPublic();

        $collections = (clone $requete)
            ->withCount('pagesMontrees')
            ->orderByDesc('maj_le')
            ->orderByDesc('id')
            ->offset($pagination->decalage())
            ->limit($pagination->taille)
            ->get();

        return response()->json([
            'lot' => $pagination->lot,
            'taille' => $pagination->taille,
            'total' => $requete->count(),
            'elements' => CollectionPubliqueResource::collection($collections),
        ]);
    }

    /**
     * GET /collections/{id} : une collection publique, avec ses pages dans l'ordre. Privée,
     * masquée ou inexistante : la même 404, pour ne rien laisser deviner.
     */
    public function collection(string $id): JsonResponse
    {
        $collection = ctype_digit($id) ? Collection::query()->visiblesDuPublic()->find($id) : null;

        if ($collection === null) {
            throw ErreurApi::introuvable('id', 'Cette ressource n\'existe pas ou n\'est pas visible.');
        }

        return (new CollectionPubliqueResource($collection->load('pagesMontrees.adresse.bibliotheque')))->response();
    }

    /**
     * GET /pages-populaires : score = somme des votes + nombre de marque-pages, total anonyme.
     * Une page marquée par un texte banni appliqué n'apparaît pas.
     */
    public function pagesPopulaires(Request $request): JsonResponse
    {
        $taille = Pagination::taille($request);

        $pages = Popularite::adressesAvecScore()
            ->with('bibliotheque')
            ->whereNotNull('adresses.page')
            ->whereNull('adresses.texte_banni_id')
            ->tap(Popularite::scorePositif(...))
            ->orderByDesc('score')
            ->orderBy('adresses.id')
            ->limit($taille)
            ->get();

        return response()->json([
            'elements' => $pages->map(fn (Adresse $adresse) => [
                'bibliotheque' => $adresse->bibliotheque->identifiant,
                'adresse' => $adresse->ecriture(),
                'score' => (int) $adresse->getAttribute('score'),
            ])->all(),
        ]);
    }
}
