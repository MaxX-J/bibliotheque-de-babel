<?php

namespace App\Http\Controllers\App;

use App\Bibliotheque\PageDesignee;
use App\Bibliotheque\Popularite;
use App\Http\Controllers\Controller;
use App\Http\Requests\App\VoterRequest;
use App\Http\Requetes\Pagination;
use App\Http\Resources\VoteResource;
use App\Models\Utilisateur;
use App\Models\Vote;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Les votes d'un membre : un par page, +1 ou −1 (M7, règle 10).
 */
class VoteController extends Controller
{
    /**
     * PUT /app/pages/{adresse}/vote : enregistre ou remplace le vote.
     *
     * PUT et non POST : envoyer deux fois le même vote donne le même résultat (idempotent).
     */
    public function voter(VoterRequest $request, string $adresse): JsonResponse
    {
        // VoterRequest a validé la valeur (1 ou -1) et l'adresse, et préparé la page visée.
        $page = $request->page();
        $donnees = $request->validated();

        // La page doit exister dans la table adresses pour qu'on puisse y attacher un vote.
        $enregistree = $page->enregistrer();

        // upsert = INSERT, ou UPDATE si la ligne existe déjà. La clé unique
        // (utilisateur_id, adresse_id) garantit un seul vote par membre et par page,
        // même si deux requêtes arrivent en même temps.
        Vote::query()->upsert(
            // Les lignes à écrire.
            [[
                'utilisateur_id' => $request->user()->id,
                'adresse_id' => $enregistree->id,
                'valeur' => (int) $donnees['valeur'],
                'cree_le' => now(),
            ]],
            // Les colonnes qui identifient une ligne existante.
            ['utilisateur_id', 'adresse_id'],
            // Les colonnes mises à jour si la ligne existe.
            ['valeur', 'cree_le'],
        );

        return response()->json([
            'bibliotheque' => $page->bibliotheque->identifiant,
            'adresse' => $adresse,
            'mon_vote' => (int) $donnees['valeur'],
            // Le score recalculé, pour que le front l'affiche sans recharger la page.
            'score' => Popularite::scoreDe($enregistree),
        ]);
    }

    /**
     * DELETE /app/pages/{adresse}/vote : retire le vote ; sans vote, la réponse est la même.
     */
    public function retirer(Request $request, string $adresse): JsonResponse
    {
        $page = PageDesignee::depuis($adresse, $request->query('bibliotheque'));
        // trouver() et non enregistrer() : pas besoin de créer la page pour retirer un vote.
        $enregistree = $page->trouver();

        if ($enregistree !== null) {
            // Le where sur utilisateur_id empêche de supprimer le vote d'un autre membre.
            Vote::query()
                ->where('utilisateur_id', $request->user()->id)
                ->where('adresse_id', $enregistree->id)
                ->delete();
        }

        return response()->json([
            'bibliotheque' => $page->bibliotheque->identifiant,
            'adresse' => $adresse,
            'mon_vote' => null,
            'score' => Popularite::scoreDe($enregistree),
        ]);
    }

    /**
     * GET /app/moi/votes : du plus récent au plus ancien.
     */
    public function mesVotes(Request $request): JsonResponse
    {
        $pagination = Pagination::depuis($request);
        /** @var Utilisateur $membre */
        $membre = $request->user();
        $requete = Vote::query()->where('utilisateur_id', $membre->id);

        // Même schéma de pagination que les autres listes : clone pour garder la requête
        // du total intacte, with() contre le N+1, deux tris pour un ordre stable.
        $votes = (clone $requete)
            ->with('adresse.bibliotheque')
            ->orderByDesc('cree_le')
            ->orderByDesc('adresse_id')
            ->offset($pagination->decalage())
            ->limit($pagination->taille)
            ->get();

        return response()->json([
            'lot' => $pagination->lot,
            'taille' => $pagination->taille,
            'total' => $requete->count(),
            'elements' => VoteResource::collection($votes),
        ]);
    }
}
