<?php

namespace App\Http\Controllers\App;

use App\Bibliotheque\Recherche;
use App\Exceptions\ErreurApi;
use App\Http\Controllers\Controller;
use App\Http\Requetes\Lecteur;
use App\Http\Requetes\Pagination;
use App\Http\Resources\RechercheResource;
use App\Models\ActiviteJour;
use App\Models\Bibliotheque;
use App\Models\Recherche as RechercheEnregistree;
use App\Models\Utilisateur;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Chercher dans notre bibliothèque (V4, V5, V6) et l'historique du membre (M8, règle 12).
 */
class RechercheController extends Controller
{
    /**
     * POST /app/recherches : même traitement que POST /recherches. Pour un membre, la
     * recherche est gardée dans son historique ; pour un visiteur, il ne reste qu'un compteur.
     */
    public function chercher(Request $request, Recherche $recherche): JsonResponse
    {
        // Le service Recherche valide le texte et le mode, puis demande au moteur l'adresse
        // où ce texte apparaît. Même code que la porte réseau (B2).
        $resultat = $recherche->chercher($request->input('texte'), $request->input('mode'));
        self::garder(Lecteur::depuis($request), $resultat['texte_normalise'], $resultat['mode'], 'locale');

        // L'opérateur + sur deux tableaux les fusionne : on ajoute la clé bibliotheque en tête.
        return response()->json(['bibliotheque' => Bibliotheque::locale()->identifiant] + $resultat);
    }

    /**
     * Garde la trace d'une recherche : le compteur du jour toujours, l'historique pour un
     * membre. L'adresse trouvée n'est pas gardée : la même recherche la redonne.
     */
    public static function garder(?Utilisateur $membre, string $texte, string $mode, string $portee): void
    {
        // Les statistiques ne gardent qu'un compteur par jour, rien sur le visiteur.
        ActiviteJour::compter('recherches');

        // L'historique ne connaît que les modes de l'interface (V5) : le mode page sert à l'import.
        if ($membre !== null && in_array($mode, ['exact', 'bruit'], true)) {
            RechercheEnregistree::query()->create([
                'utilisateur_id' => $membre->id,
                'texte' => $texte,
                'mode' => $mode,
                'portee' => $portee,
            ]);
        }
    }

    /**
     * GET /app/moi/recherches : de la plus récente à la plus ancienne.
     */
    public function historique(Request $request): JsonResponse
    {
        $pagination = Pagination::depuis($request);
        // Seulement l'historique du membre connecté.
        $requete = RechercheEnregistree::query()->where('utilisateur_id', $request->user()->id);

        $recherches = (clone $requete)
            ->orderByDesc('cree_le')
            ->orderByDesc('id')
            ->offset($pagination->decalage())
            ->limit($pagination->taille)
            ->get();

        return response()->json([
            'lot' => $pagination->lot,
            'taille' => $pagination->taille,
            'total' => $requete->count(),
            'elements' => RechercheResource::collection($recherches),
        ]);
    }

    /**
     * DELETE /app/moi/recherches : vide l'historique.
     */
    public function vider(Request $request): Response
    {
        // Un seul DELETE SQL pour tout l'historique du membre.
        RechercheEnregistree::query()->where('utilisateur_id', $request->user()->id)->delete();

        return response()->noContent();
    }

    /**
     * DELETE /app/moi/recherches/{id}
     */
    public function effacer(Request $request, string $id): Response
    {
        // ctype_digit : l'id doit être un nombre, sinon 404 sans requête SQL.
        // Le where sur utilisateur_id fait qu'une recherche d'un autre membre donne aussi 404.
        $recherche = ctype_digit($id)
            ? RechercheEnregistree::query()->where('utilisateur_id', $request->user()->id)->find($id)
            : null;

        // ?? throw : lève l'erreur si $recherche vaut null, sinon supprime.
        ($recherche ?? throw ErreurApi::introuvable('id', 'Cette recherche n\'existe pas.'))->delete();

        return response()->noContent();
    }
}
