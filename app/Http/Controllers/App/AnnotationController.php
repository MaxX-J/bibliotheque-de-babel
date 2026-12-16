<?php

namespace App\Http\Controllers\App;

use App\Bibliotheque\PageDesignee;
use App\Http\Controllers\Controller;
use App\Http\Requests\App\CreerAnnotationRequest;
use App\Http\Requests\App\ModifierAnnotationRequest;
use App\Http\Requetes\Pagination;
use App\Http\Resources\AnnotationResource;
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
 *
 * Toutes ces routes sont derrière auth:sanctum : $request->user() est toujours le membre.
 */
class AnnotationController extends Controller
{
    /**
     * Injection par le constructeur : Laravel crée VerificationTextesBannis et le passe ici.
     * « private readonly » déclare et remplit la propriété en une ligne (promotion de propriété).
     */
    public function __construct(private readonly VerificationTextesBannis $verification) {}

    /**
     * GET /app/moi/annotations : publiques et privées, de la plus récente à la plus ancienne.
     */
    public function index(Request $request): JsonResponse
    {
        // ?lot=1&taille=20 : lus et vérifiés par Pagination (422 si invalides).
        $pagination = Pagination::depuis($request);
        $requete = $this->mesAnnotations($request);

        // clone : la même requête sert deux fois, une pour la page de résultats, une pour
        // le total. Sans clone, orderBy et limit modifieraient aussi la requête du count().
        $annotations = (clone $requete)
            // Chargement anticipé (eager loading) : 3 requêtes SQL au total au lieu d'une
            // par annotation pour l'adresse, sa bibliothèque et l'auteur (problème N+1).
            ->with(['adresse.bibliotheque', 'utilisateur'])
            ->orderByDesc('cree_le')
            // Deuxième tri par id : deux annotations créées à la même seconde gardent un
            // ordre stable d'une page de résultats à l'autre.
            ->orderByDesc('id')
            ->offset($pagination->decalage())
            ->limit($pagination->taille)
            ->get();

        // Le format paginé du contrat : lot, taille, total, elements.
        return response()->json([
            'lot' => $pagination->lot,
            'taille' => $pagination->taille,
            'total' => $requete->count(),
            // La Resource transforme chaque modèle en JSON du contrat.
            'elements' => AnnotationResource::collection($annotations),
        ]);
    }

    /**
     * POST /app/moi/annotations
     *
     * Le type CreerAnnotationRequest suffit à lancer la validation : si une règle échoue,
     * Laravel répond 422 avant même d'entrer dans cette méthode.
     */
    public function store(CreerAnnotationRequest $request): JsonResponse
    {
        // Seulement les champs validés : un champ en trop envoyé par le client est ignoré.
        $donnees = $request->validated();

        // La page annotée, chez nous ou chez un pair : on la retrouve en base, ou on la crée.
        $adresse = PageDesignee::depuis($donnees['adresse'], $donnees['bibliotheque'] ?? null)->enregistrer();
        /** @var Utilisateur $membre */
        $membre = $request->user();

        // Créer par la relation : Eloquent remplit lui-même utilisateur_id avec l'id du membre.
        // Le client ne peut donc pas créer une annotation au nom de quelqu'un d'autre.
        $annotation = $membre->annotations()->create([
            'adresse_id' => $adresse->id,
            'contenu' => $donnees['contenu'],
            'est_publique' => $donnees['est_publique'],
        ]);

        // Une annotation publique publie la page : on vérifie qu'elle ne contient pas un texte banni.
        if ($annotation->est_publique) {
            $this->verification->verifier($adresse);
        }

        // 201 Created : une ressource a été créée.
        return $this->ressource($annotation)->response()->setStatusCode(201);
    }

    /**
     * PATCH /app/moi/annotations/{id} : seuls les champs envoyés changent.
     */
    public function update(ModifierAnnotationRequest $request): JsonResponse
    {
        // La FormRequest a déjà trouvé l'annotation et vérifié qu'elle est au membre (404 sinon).
        $annotation = $request->annotation();
        // validated() ne contient que les champs envoyés (règle « sometimes ») : PATCH partiel.
        $annotation->update($request->validated());

        // Passer une annotation en publique, c'est publier la page : nouvelle vérification.
        if ($annotation->est_publique) {
            $this->verification->verifier($annotation->adresse);
        }

        return $this->ressource($annotation)->response();
    }

    /**
     * DELETE /app/moi/annotations/{id} : ses signalements partent avec elle (règle 13).
     */
    public function destroy(string $id): Response
    {
        // 404 si l'id n'existe pas (ou n'est pas un nombre).
        $annotation = Annotation::trouverOuEchouer($id, 'Cette annotation n\'existe pas.');
        // Appelle AnnotationPolicy::delete. Si l'annotation est à quelqu'un d'autre, la Policy
        // répond 404 et non 403 : on ne révèle pas qu'elle existe.
        Gate::authorize('delete', $annotation);
        // Les signalements sont supprimés par la base (clé étrangère en cascade).
        $annotation->delete();

        // 204 No Content : réussi, rien à renvoyer.
        return response()->noContent();
    }

    /**
     * Le point de départ de toutes les requêtes : seulement les annotations du membre.
     *
     * @return Builder<Annotation>
     */
    private function mesAnnotations(Request $request): Builder
    {
        return Annotation::query()->where('utilisateur_id', $request->user()->id);
    }

    private function ressource(Annotation $annotation): AnnotationResource
    {
        // refresh() relit la ligne en base (dates et valeurs par défaut posées par SQL),
        // load() charge les relations dont la Resource a besoin.
        return new AnnotationResource($annotation->refresh()->load(['adresse.bibliotheque', 'utilisateur']));
    }
}
