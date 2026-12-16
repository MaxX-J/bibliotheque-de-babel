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
        // visiblesDuPublic() est un scope local du modèle Collection :
        // WHERE est_publique = true AND masque_le IS NULL, écrit une seule fois et réutilisé.
        $requete = Collection::query()->visiblesDuPublic();

        $collections = (clone $requete)
            // Le nombre de pages que le public voit (sans les pages bannies).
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
        // Privée, masquée ou inexistante : find() renvoie null dans les trois cas, donc la même 404.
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
        // Une seule liste (pas de lots) : seulement ?taille=, borné par le contrat.
        $taille = Pagination::taille($request);

        // Une requête qui calcule le score de chaque page en SQL : somme des votes
        // + nombre de marque-pages (sous-requêtes), puis tri et limite côté base.
        $pages = Popularite::adressesAvecScore()
            ->with('bibliotheque')
            // Seulement des pages (un livre n'a pas de numéro de page).
            ->whereNotNull('adresses.page')
            ->whereNull('adresses.texte_banni_id')
            // tap() applique une fonction à la requête ; (...) transforme la méthode en fonction.
            // scorePositif garde les pages dont le score est supérieur à 0.
            ->tap(Popularite::scorePositif(...))
            ->orderByDesc('score')
            ->orderBy('adresses.id')
            ->limit($taille)
            ->get();

        return response()->json([
            'elements' => $pages->map(fn (Adresse $adresse) => [
                'bibliotheque' => $adresse->bibliotheque->identifiant,
                'adresse' => $adresse->ecriture(),
                // score n'est pas une colonne de la table : c'est l'alias calculé par la requête.
                'score' => (int) $adresse->getAttribute('score'),
            ])->all(),
        ]);
    }
}
