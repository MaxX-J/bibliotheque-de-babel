<?php

namespace App\Http\Controllers\App;

use App\Exceptions\ErreurApi;
use App\Http\Controllers\Controller;
use App\Http\Requetes\Lecteur;
use App\Http\Requetes\Pagination;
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
    private const MESSAGES = [
        'cible.required' => 'La cible est obligatoire.',
        'cible.array' => 'La cible doit être un objet { type, id }.',
        'cible.type.required' => 'Le type de cible est obligatoire.',
        'cible.type.in' => 'Le type de cible doit être annotation, collection ou lien_court.',
        'cible.id.required' => 'L\'identifiant de la cible est obligatoire.',
        'cible.id.string' => 'L\'identifiant de la cible doit être une chaîne.',
        'motif.required' => 'Le motif est obligatoire.',
        'motif.string' => 'Le motif doit être une chaîne de caractères.',
        'motif.max' => 'Le motif fait au plus 500 caractères.',
    ];

    /**
     * POST /app/signalements : ouvert aux visiteurs. Un membre qui signale deux fois le même
     * contenu reçoit son signalement existant (200), pas un doublon.
     */
    public function store(Request $request): JsonResponse
    {
        $auteur = Lecteur::depuis($request);

        $donnees = $request->validate([
            'cible' => ['required', 'array'],
            'cible.type' => ['required', 'string', 'in:annotation,collection,lien_court'],
            'cible.id' => ['required', 'string'],
            'motif' => ['required', 'string', 'max:500'],
        ], self::MESSAGES);

        $colonne = self::cible($donnees['cible']['type'], $donnees['cible']['id']);

        if ($auteur !== null) {
            $existant = Signalement::query()->where('auteur_id', $auteur->id)->where($colonne)->first();

            if ($existant !== null) {
                return response()->json(self::versTableau($existant));
            }
        }

        $signalement = Signalement::query()->create($colonne + [
            'auteur_id' => $auteur?->id,
            'motif' => $donnees['motif'],
            'statut' => 'en_attente',
        ]);

        return response()->json(self::versTableau($signalement->refresh()), 201);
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
            'elements' => $signalements->map(self::versTableau(...))->all(),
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

        return match ($type) {
            'annotation' => ['annotation_id' => (ctype_digit($id)
                ? Annotation::query()->where('est_publique', true)->whereNull('masque_le')->find($id)?->id
                : null) ?? throw $introuvable],
            'collection' => ['collection_id' => (ctype_digit($id)
                ? Collection::query()->visiblesDuPublic()->find($id)?->id
                : null) ?? throw $introuvable],
            'lien_court' => ['lien_court_id' => LienCourt::query()->where('slug', $id)->whereNull('masque_le')->value('id')
                ?? throw $introuvable],
        };
    }

    /**
     * @return array<string, mixed>
     */
    private static function versTableau(Signalement $signalement): array
    {
        $cible = match (true) {
            $signalement->annotation_id !== null => ['type' => 'annotation', 'id' => (string) $signalement->annotation_id],
            $signalement->collection_id !== null => ['type' => 'collection', 'id' => (string) $signalement->collection_id],
            default => ['type' => 'lien_court', 'id' => LienCourt::query()->whereKey($signalement->lien_court_id)->value('slug')],
        };

        return [
            'id' => (string) $signalement->id,
            'cible' => $cible,
            'motif' => $signalement->motif,
            'statut' => $signalement->statut,
            'cree_le' => $signalement->cree_le->toIso8601String(),
        ];
    }
}
