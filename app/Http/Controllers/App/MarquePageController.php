<?php

namespace App\Http\Controllers\App;

use App\Bibliotheque\PageDesignee;
use App\Bibliotheque\Validation;
use App\Exceptions\ErreurApi;
use App\Http\Controllers\Controller;
use App\Http\Requests\App\CreerMarquePageRequest;
use App\Http\Requests\App\ModifierMarquePageRequest;
use App\Http\Requetes\Pagination;
use App\Http\Resources\MarquePageResource;
use App\Models\Adresse;
use App\Models\Bibliotheque;
use App\Models\MarquePage;
use App\Models\Utilisateur;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * Les marque-pages d'un membre, toujours privés (M2, M3, M13, règle 7).
 */
class MarquePageController extends Controller
{
    /**
     * GET /app/moi/marque-pages : du plus récent au plus ancien. Filtres : bibliotheque, et
     * livre (une adresse sans « :page », dans la bibliothèque filtrée, ou la locale).
     */
    public function index(Request $request): JsonResponse
    {
        $pagination = Pagination::depuis($request);
        $requete = $this->mesMarquePages($request);
        // Filtres facultatifs passés dans l'URL : ?bibliotheque=…&livre=…
        $filtreBibliotheque = $request->query('bibliotheque');
        $filtreLivre = $request->query('livre');

        // Un identifiant de bibliothèque : minuscules, chiffres et tirets, 2 à 32 caractères.
        if ($filtreBibliotheque !== null && (! is_string($filtreBibliotheque) || preg_match('/\A[a-z0-9][a-z0-9-]{1,31}\z/', $filtreBibliotheque) !== 1)) {
            throw ErreurApi::une('ERR_INVALID_PARAMETER', 'bibliotheque', 'La bibliothèque doit être un identifiant du réseau.', 422);
        }

        if ($filtreLivre !== null) {
            // Validation::valider applique les règles du contrat à l'adresse (null si invalide).
            $livre = is_string($filtreLivre) ? Validation::valider($filtreLivre)->adresse : null;

            if ($livre === null || ! $livre->estUnLivre()) {
                throw ErreurApi::une('ERR_INVALID_PARAMETER', 'livre', 'Le livre doit être une adresse valide sans « :page ».', 422);
            }

            // whereHas : garder les marque-pages dont l'adresse appartient à ce livre.
            // L'empreinte du livre est un hash : chercher sur une colonne indexée est rapide,
            // alors que l'hexagone peut faire 3 000 caractères.
            $requete->whereHas('adresse', fn (Builder $adresse) => $adresse->where('empreinte_livre', Adresse::empreinteDe($livre)));
            // ??= : si aucune bibliothèque n'est filtrée, le livre est cherché chez nous.
            $filtreBibliotheque ??= Bibliotheque::locale()->identifiant;
        }

        if ($filtreBibliotheque !== null) {
            // whereHas sur une relation imbriquée : marque-page -> adresse -> bibliothèque.
            $requete->whereHas('adresse.bibliotheque', fn (Builder $bibliotheque) => $bibliotheque->where('identifiant', $filtreBibliotheque));
        }

        // clone : la requête filtrée sert aussi au total, sans orderBy ni limit.
        $marquePages = (clone $requete)
            ->with('adresse.bibliotheque')
            ->orderByDesc('cree_le')
            ->orderByDesc('id')
            ->offset($pagination->decalage())
            ->limit($pagination->taille)
            ->get();

        return response()->json([
            'lot' => $pagination->lot,
            'taille' => $pagination->taille,
            'total' => $requete->count(),
            'elements' => MarquePageResource::collection($marquePages),
        ]);
    }

    /**
     * POST /app/moi/marque-pages : une page d'ici ou d'ailleurs, une seule fois par membre.
     */
    public function store(CreerMarquePageRequest $request): JsonResponse
    {
        $donnees = $request->validated();

        $adresse = PageDesignee::depuis($donnees['adresse'], $donnees['bibliotheque'] ?? null)->enregistrer();
        /** @var Utilisateur $membre */
        $membre = $request->user();

        // Un seul marque-page par page et par membre : 409 ERR_ALREADY_EXISTS sinon.
        // (Une clé unique en base protège aussi contre deux requêtes simultanées.)
        if ($membre->marquePages()->where('adresse_id', $adresse->id)->exists()) {
            throw ErreurApi::doublon('adresse', 'Cette page est déjà dans vos marque-pages.');
        }

        // Créé par la relation : utilisateur_id est rempli avec le membre connecté.
        $marquePage = $membre->marquePages()->create([
            'adresse_id' => $adresse->id,
            'titre' => $donnees['titre'] ?? null,
        ]);

        return (new MarquePageResource($marquePage->load('adresse.bibliotheque')))->response()->setStatusCode(201);
    }

    /**
     * PATCH /app/moi/marque-pages/{id} : change le titre (null le retire).
     */
    public function update(ModifierMarquePageRequest $request): JsonResponse
    {
        // Trouvé et autorisé par la FormRequest : 404 s'il n'existe pas ou n'est pas au membre.
        $marquePage = $request->marquePage();
        $marquePage->update(['titre' => $request->validated('titre')]);

        return (new MarquePageResource($marquePage->load('adresse.bibliotheque')))->response();
    }

    /**
     * DELETE /app/moi/marque-pages/{id}
     */
    public function destroy(string $id): Response
    {
        // 404 si l'id n'existe pas, puis la Policy : 404 aussi s'il est à un autre membre.
        $marquePage = MarquePage::trouverOuEchouer($id, 'Ce marque-page n\'existe pas.');
        Gate::authorize('delete', $marquePage);
        $marquePage->delete();

        return response()->noContent();
    }

    /**
     * @return Builder<MarquePage>
     */
    private function mesMarquePages(Request $request): Builder
    {
        return MarquePage::query()->where('utilisateur_id', $request->user()->id);
    }
}
