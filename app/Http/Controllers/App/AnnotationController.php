<?php

namespace App\Http\Controllers\App;

use App\Bibliotheque\PageDesignee;
use App\Exceptions\ErreurApi;
use App\Http\Controllers\Controller;
use App\Http\Requetes\Pagination;
use App\Http\Ressources\AnnotationRessource;
use App\Models\Annotation;
use App\Models\Utilisateur;
use App\Moderation\VerificationTextesBannis;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Les annotations d'un membre sur une page d'ici ou d'ailleurs, publiques ou privées
 * (M6, règle 9). Une annotation publique est vérifiée comme tout ce qui est publié.
 */
class AnnotationController extends Controller
{
    private const MESSAGES = [
        'adresse.required' => 'L\'adresse est obligatoire.',
        'adresse.string' => 'L\'adresse doit être une chaîne de caractères.',
        'bibliotheque.string' => 'La bibliothèque doit être un identifiant.',
        'contenu.required' => 'Le contenu est obligatoire.',
        'contenu.filled' => 'Le contenu ne peut pas être vide.',
        'contenu.string' => 'Le contenu doit être une chaîne de caractères.',
        'contenu.max' => 'Une annotation fait au plus 2 000 caractères.',
        'est_publique.required' => 'est_publique est obligatoire.',
        'est_publique.boolean' => 'est_publique doit valoir true ou false.',
    ];

    public function __construct(private readonly VerificationTextesBannis $verification) {}

    /**
     * GET /app/moi/annotations : publiques et privées, de la plus récente à la plus ancienne.
     */
    public function index(Request $request): JsonResponse
    {
        $pagination = Pagination::depuis($request);
        $requete = $this->mesAnnotations($request);

        $annotations = (clone $requete)
            ->with(['adresse.bibliotheque', 'utilisateur'])
            ->orderByDesc('cree_le')
            ->orderByDesc('id')
            ->offset($pagination->decalage())
            ->limit($pagination->taille)
            ->get();

        return response()->json([
            'lot' => $pagination->lot,
            'taille' => $pagination->taille,
            'total' => $requete->count(),
            'elements' => $annotations->map(fn (Annotation $annotation) => AnnotationRessource::versTableau($annotation, $request->user()))->all(),
        ]);
    }

    /**
     * POST /app/moi/annotations
     */
    public function store(Request $request): JsonResponse
    {
        $donnees = $request->validate([
            'adresse' => ['required', 'string'],
            'bibliotheque' => ['nullable', 'string'],
            'contenu' => ['required', 'string', 'max:2000'],
            'est_publique' => ['required', 'boolean:strict'],
        ], self::MESSAGES);

        $adresse = PageDesignee::depuis($donnees['adresse'], $donnees['bibliotheque'] ?? null)->enregistrer();
        /** @var Utilisateur $membre */
        $membre = $request->user();

        $annotation = $membre->annotations()->create([
            'adresse_id' => $adresse->id,
            'contenu' => $donnees['contenu'],
            'est_publique' => $donnees['est_publique'],
        ]);

        if ($annotation->est_publique) {
            $this->verification->verifier($adresse);
        }

        return response()->json($this->versTableau($annotation, $membre), 201);
    }

    /**
     * PATCH /app/moi/annotations/{id} : seuls les champs envoyés changent.
     */
    public function update(Request $request, string $id): JsonResponse
    {
        $annotation = $this->trouver($request, $id);

        if (! $request->hasAny(['contenu', 'est_publique'])) {
            throw ErreurApi::une('ERR_INVALID_PARAMETER', null, 'Aucun champ à modifier : contenu ou est_publique.', 422);
        }

        $donnees = $request->validate([
            'contenu' => ['sometimes', 'filled', 'string', 'max:2000'],
            'est_publique' => ['sometimes', 'boolean:strict'],
        ], self::MESSAGES);

        $annotation->update($donnees);

        if ($annotation->est_publique) {
            $this->verification->verifier($annotation->adresse);
        }

        return response()->json($this->versTableau($annotation, $request->user()));
    }

    /**
     * DELETE /app/moi/annotations/{id} : ses signalements partent avec elle (règle 13).
     */
    public function destroy(Request $request, string $id): Response
    {
        $this->trouver($request, $id)->delete();

        return response()->noContent();
    }

    /**
     * @return Builder<Annotation>
     */
    private function mesAnnotations(Request $request): Builder
    {
        return Annotation::query()->where('utilisateur_id', $request->user()->id);
    }

    /**
     * L'annotation d'un autre membre répond 404, comme une annotation inexistante.
     */
    private function trouver(Request $request, string $id): Annotation
    {
        $annotation = ctype_digit($id) ? $this->mesAnnotations($request)->find($id) : null;

        return $annotation ?? throw ErreurApi::introuvable('id', 'Cette annotation n\'existe pas.');
    }

    /**
     * @return array<string, mixed>
     */
    private function versTableau(Annotation $annotation, Utilisateur $membre): array
    {
        return AnnotationRessource::versTableau($annotation->refresh()->load(['adresse.bibliotheque', 'utilisateur']), $membre);
    }
}
