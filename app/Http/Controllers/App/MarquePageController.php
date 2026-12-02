<?php

namespace App\Http\Controllers\App;

use App\Bibliotheque\PageDesignee;
use App\Bibliotheque\Validation;
use App\Exceptions\ErreurApi;
use App\Http\Controllers\Controller;
use App\Http\Requests\App\CreerMarquePageRequest;
use App\Http\Requests\App\ModifierMarquePageRequest;
use App\Http\Requetes\Pagination;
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
        $filtreBibliotheque = $request->query('bibliotheque');
        $filtreLivre = $request->query('livre');

        if ($filtreBibliotheque !== null && (! is_string($filtreBibliotheque) || preg_match('/\A[a-z0-9][a-z0-9-]{1,31}\z/', $filtreBibliotheque) !== 1)) {
            throw ErreurApi::une('ERR_INVALID_PARAMETER', 'bibliotheque', 'La bibliothèque doit être un identifiant du réseau.', 422);
        }

        if ($filtreLivre !== null) {
            $livre = is_string($filtreLivre) ? Validation::valider($filtreLivre)->adresse : null;

            if ($livre === null || ! $livre->estUnLivre()) {
                throw ErreurApi::une('ERR_INVALID_PARAMETER', 'livre', 'Le livre doit être une adresse valide sans « :page ».', 422);
            }

            $requete->whereHas('adresse', fn (Builder $adresse) => $adresse->where('empreinte_livre', Adresse::empreinteDe($livre)));
            $filtreBibliotheque ??= Bibliotheque::locale()->identifiant;
        }

        if ($filtreBibliotheque !== null) {
            $requete->whereHas('adresse.bibliotheque', fn (Builder $bibliotheque) => $bibliotheque->where('identifiant', $filtreBibliotheque));
        }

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
            'elements' => $marquePages->map(self::versTableau(...))->all(),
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

        if ($membre->marquePages()->where('adresse_id', $adresse->id)->exists()) {
            throw ErreurApi::doublon('adresse', 'Cette page est déjà dans vos marque-pages.');
        }

        $marquePage = $membre->marquePages()->create([
            'adresse_id' => $adresse->id,
            'titre' => $donnees['titre'] ?? null,
        ]);

        return response()->json(self::versTableau($marquePage->load('adresse.bibliotheque')), 201);
    }

    /**
     * PATCH /app/moi/marque-pages/{id} : change le titre (null le retire).
     */
    public function update(ModifierMarquePageRequest $request): JsonResponse
    {
        $marquePage = $request->marquePage();
        $marquePage->update(['titre' => $request->validated('titre')]);

        return response()->json(self::versTableau($marquePage->load('adresse.bibliotheque')));
    }

    /**
     * DELETE /app/moi/marque-pages/{id}
     */
    public function destroy(string $id): Response
    {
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

    /**
     * @return array<string, mixed>
     */
    private static function versTableau(MarquePage $marquePage): array
    {
        return [
            'id' => (string) $marquePage->id,
            'bibliotheque' => $marquePage->adresse->bibliotheque->identifiant,
            'adresse' => $marquePage->adresse->ecriture(),
            'titre' => $marquePage->titre,
            'a_convertir' => $marquePage->a_convertir,
            'cree_le' => $marquePage->cree_le->toIso8601String(),
        ];
    }
}
