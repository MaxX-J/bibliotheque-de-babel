<?php

namespace App\Http\Controllers\App;

use App\Exceptions\ErreurApi;
use App\Http\Controllers\Controller;
use App\Http\Requests\App\CreerSignalementRequest;
use App\Http\Requetes\Lecteur;
use App\Http\Requetes\Pagination;
use App\Http\Resources\SignalementResource;
use App\Models\Annotation;
use App\Models\Collection;
use App\Models\LienCourt;
use App\Models\Signalement;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Signaler un contenu publié de cette bibliothèque : une annotation publique, une collection
 * publique ou un lien court (V17, V18, règle 13). On ne signale jamais une page.
 */
class SignalementController extends Controller
{
    /**
     * POST /app/signalements : ouvert aux visiteurs. Un membre qui signale deux fois le même
     * contenu reçoit son signalement existant (200), pas un doublon.
     */
    public function store(CreerSignalementRequest $request): JsonResponse
    {
        // null pour un visiteur : un visiteur peut signaler, le signalement n'a alors pas d'auteur.
        $auteur = Lecteur::depuis($request);
        $donnees = $request->validated();

        // Par exemple ['annotation_id' => 12] : la colonne à remplir selon le type de contenu.
        $colonne = self::cible($donnees['cible']['type'], $donnees['cible']['id']);

        if ($auteur !== null) {
            // where($colonne) avec un tableau : WHERE annotation_id = 12 (par exemple).
            $existant = Signalement::query()->where('auteur_id', $auteur->id)->where($colonne)->first();

            if ($existant !== null) {
                return (new SignalementResource($existant))->response();
            }
        }

        // ?-> (nullsafe) : $auteur?->id vaut null si $auteur est null, sans erreur.
        $signalement = Signalement::query()->create($colonne + [
            'auteur_id' => $auteur?->id,
            'motif' => $donnees['motif'],
            'statut' => 'en_attente',
        ]);

        // refresh() relit la ligne : le statut et la date par défaut viennent de la base.
        return (new SignalementResource($signalement->refresh()))->response()->setStatusCode(201);
    }

    /**
     * GET /app/moi/signalements : ce que le membre a signalé, pour ne plus le lui montrer (V18).
     */
    public function mesSignalements(Request $request): JsonResponse
    {
        $pagination = Pagination::depuis($request);
        $requete = Signalement::query()->where('auteur_id', $request->user()->id);

        $signalements = (clone $requete)
            ->orderByDesc('cree_le')
            ->orderByDesc('id')
            ->offset($pagination->decalage())
            ->limit($pagination->taille)
            ->get();

        return response()->json([
            'lot' => $pagination->lot,
            'taille' => $pagination->taille,
            'total' => $requete->count(),
            'elements' => SignalementResource::collection($signalements),
        ]);
    }

    /**
     * Le contenu visé doit être publié ici et visible du public ; sinon 404.
     *
     * @return array<string, int> la colonne de la cible et son identifiant
     */
    private static function cible(string $type, string $id): array
    {
        $introuvable = ErreurApi::introuvable('id', 'Ce contenu n\'existe pas ou n\'est pas publié.');

        // match : comme un switch, mais strict (===) et qui renvoie une valeur.
        // Chaque cible n'est signalable que si elle est publiée et pas masquée.
        // find(...)?->id donne null si rien n'est trouvé, et ?? throw lève alors la 404.
        return match ($type) {
            'annotation' => ['annotation_id' => (ctype_digit($id)
                ? Annotation::query()->where('est_publique', true)->whereNull('masque_le')->find($id)?->id
                : null) ?? throw $introuvable],
            'collection' => ['collection_id' => (ctype_digit($id)
                ? Collection::query()->visiblesDuPublic()->find($id)?->id
                : null) ?? throw $introuvable],
            'lien_court' => ['lien_court_id' => LienCourt::query()->where('slug', $id)->whereNull('masque_le')->value('id')
                ?? throw $introuvable],
            // Ne devrait pas arriver : CreerSignalementRequest n'accepte que ces trois types.
            default => throw $introuvable,
        };
    }
}
