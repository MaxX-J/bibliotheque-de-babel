<?php

namespace App\Http\Controllers\App;

use App\Bibliotheque\PageDesignee;
use App\Http\Controllers\Controller;
use App\Http\Requests\App\CreerAnnotationRequest;
use App\Http\Requests\App\ModifierAnnotationRequest;
use App\Http\Requetes\Pagination;
use App\Http\Ressources\AnnotationRessource;
use App\Models\Annotation;
use App\Models\Utilisateur;
use App\Moderation\VerificationTextesBannis;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * Les annotations d'un membre sur une page d'ici ou d'ailleurs, publiques ou privées
 * (M6, règle 9). Une annotation publique est vérifiée comme tout ce qui est publié.
 */
class AnnotationController extends Controller
{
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
    public function store(CreerAnnotationRequest $request): JsonResponse
    {
        $donnees = $request->validated();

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
    public function update(ModifierAnnotationRequest $request): JsonResponse
    {
        $annotation = $request->annotation();
        $annotation->update($request->validated());

        if ($annotation->est_publique) {
            $this->verification->verifier($annotation->adresse);
        }

        return response()->json($this->versTableau($annotation, $request->user()));
    }

    /**
     * DELETE /app/moi/annotations/{id} : ses signalements partent avec elle (règle 13).
     */
    public function destroy(string $id): Response
    {
        $annotation = Annotation::trouverOuEchouer($id, 'Cette annotation n\'existe pas.');
        Gate::authorize('delete', $annotation);
        $annotation->delete();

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
     * @return array<string, mixed>
     */
    private function versTableau(Annotation $annotation, Utilisateur $membre): array
    {
        return AnnotationRessource::versTableau($annotation->refresh()->load(['adresse.bibliotheque', 'utilisateur']), $membre);
    }
}
