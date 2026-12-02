<?php

namespace App\Http\Controllers\App;

use App\Bibliotheque\PageDesignee;
use App\Exceptions\ErreurApi;
use App\Http\Controllers\Controller;
use App\Http\Requests\App\AjouterPageRequest;
use App\Http\Requests\App\CreerCollectionRequest;
use App\Http\Requests\App\ModifierCollectionRequest;
use App\Http\Requests\App\OrdonnerPagesRequest;
use App\Http\Requetes\Pagination;
use App\Models\Adresse;
use App\Models\Collection;
use App\Models\CollectionPage;
use App\Moderation\VerificationTextesBannis;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Les collections d'un membre : des pages rangées dans l'ordre, publiques ou privées
 * (M4, M5, M13, règle 8). L'auteur voit tout, y compris ce que le public ne voit pas.
 */
class CollectionController extends Controller
{
    public function __construct(private readonly VerificationTextesBannis $verification) {}

    /**
     * GET /app/moi/collections : publiques et privées, de la plus récemment modifiée à la plus ancienne.
     */
    public function index(Request $request): JsonResponse
    {
        $pagination = Pagination::depuis($request);
        $requete = $this->mesCollections($request);

        $collections = (clone $requete)
            ->withCount('pages')
            ->orderByDesc('maj_le')
            ->orderByDesc('id')
            ->offset($pagination->decalage())
            ->limit($pagination->taille)
            ->get();

        return response()->json([
            'lot' => $pagination->lot,
            'taille' => $pagination->taille,
            'total' => $requete->count(),
            'elements' => $collections->map(fn (Collection $collection) => self::resume($collection, $collection->pages_count))->all(),
        ]);
    }

    /**
     * POST /app/moi/collections : une collection vide, privée par défaut.
     */
    public function store(CreerCollectionRequest $request): JsonResponse
    {
        $donnees = $request->validated();

        $collection = $request->user()->collections()->create([
            'nom' => $donnees['nom'],
            'description' => $donnees['description'] ?? null,
            'est_publique' => $donnees['est_publique'] ?? false,
        ]);

        return response()->json($this->detail($collection), 201);
    }

    /**
     * GET /app/moi/collections/{id}
     */
    public function show(string $id): JsonResponse
    {
        return response()->json($this->detail($this->trouver($id, 'view')));
    }

    /**
     * PATCH /app/moi/collections/{id} : seuls les champs envoyés changent. Rendre une
     * collection publique publie ses pages : elles sont vérifiées contre les textes bannis.
     */
    public function update(ModifierCollectionRequest $request): JsonResponse
    {
        $collection = $request->collection();
        $donnees = $request->validated();

        $devientPublique = ($donnees['est_publique'] ?? false) && ! $collection->est_publique;
        $collection->update($donnees);

        if ($devientPublique) {
            $collection->pages()->with('adresse.bibliotheque')->get()
                ->each(fn (CollectionPage $page) => $this->verification->verifier($page->adresse));
        }

        return response()->json($this->detail($collection));
    }

    /**
     * DELETE /app/moi/collections/{id} : ses pages, liens courts et signalements partent avec elle.
     */
    public function destroy(string $id): Response
    {
        $this->trouver($id, 'delete')->delete();

        return response()->noContent();
    }

    /**
     * POST /app/moi/collections/{id}/pages : à la fin, ou insérée à une position (les
     * suivantes sont décalées). Une même page peut revenir plusieurs fois.
     */
    public function ajouterPage(AjouterPageRequest $request): JsonResponse
    {
        $collection = $request->collection();
        $donnees = $request->validated();

        $adresses = $collection->pages()->pluck('adresse_id')->all();
        $position = $donnees['position'] ?? count($adresses) + 1;

        if ($position > count($adresses) + 1) {
            throw ErreurApi::une('ERR_INVALID_PARAMETER', 'position', 'La position dépasse la fin de la collection.', 422);
        }

        $adresse = PageDesignee::depuis($donnees['adresse'], $donnees['bibliotheque'] ?? null)->enregistrer();
        array_splice($adresses, $position - 1, 0, [$adresse->id]);
        $this->remplacerPages($collection, $adresses);

        if ($collection->est_publique) {
            $this->verification->verifier($adresse);
        }

        return response()->json($this->detail($collection));
    }

    /**
     * PUT /app/moi/collections/{id}/pages : remplace la liste par celle envoyée, dans cet
     * ordre (glisser-déposer). Toutes les erreurs d'adresse sont renvoyées d'un coup.
     */
    public function ordonnerPages(OrdonnerPagesRequest $request): JsonResponse
    {
        $collection = $request->collection();
        $donnees = $request->validated();

        $pages = [];
        $erreurs = [];
        foreach ($donnees['pages'] as $i => $page) {
            try {
                $pages[] = PageDesignee::depuis($page['adresse'], $page['bibliotheque'] ?? null);
            } catch (ErreurApi $e) {
                foreach ($e->erreurs as $erreur) {
                    $erreurs[] = ['champ' => "pages.{$i}.{$erreur['champ']}"] + $erreur;
                }
            }
        }

        if ($erreurs !== []) {
            throw ErreurApi::depuisListe($erreurs);
        }

        $avant = $collection->pages()->pluck('adresse_id')->all();
        $adresses = array_map(fn (PageDesignee $page) => $page->enregistrer(), $pages);
        $this->remplacerPages($collection, array_map(fn (Adresse $adresse) => $adresse->id, $adresses));

        if ($collection->est_publique) {
            foreach ($adresses as $adresse) {
                if (! in_array($adresse->id, $avant, true)) {
                    $this->verification->verifier($adresse);
                }
            }
        }

        return response()->json($this->detail($collection));
    }

    /**
     * DELETE /app/moi/collections/{id}/pages/{position} : les suivantes remontent d'un rang.
     */
    public function retirerPage(string $id, string $position): JsonResponse
    {
        $collection = $this->trouver($id, 'update');
        $adresses = $collection->pages()->pluck('adresse_id')->all();

        if (! ctype_digit($position) || (int) $position < 1 || (int) $position > count($adresses)) {
            throw ErreurApi::introuvable('position', 'Il n\'y a pas de page à cette position.');
        }

        array_splice($adresses, (int) $position - 1, 1);
        $this->remplacerPages($collection, $adresses);

        return response()->json($this->detail($collection));
    }

    /**
     * @return Builder<Collection>
     */
    private function mesCollections(Request $request): Builder
    {
        return Collection::query()->where('utilisateur_id', $request->user()->id);
    }

    /**
     * La collection d'un autre membre répond 404, comme une collection inexistante
     * (CollectionPolicy).
     */
    private function trouver(string $id, string $action): Collection
    {
        $collection = Collection::trouverOuEchouer($id, 'Cette collection n\'existe pas.');
        Gate::authorize($action, $collection);

        return $collection;
    }

    /**
     * Réécrit les pages de la collection, positions renumérotées à partir de 1, sans trou.
     * Réécrire évite de violer la clé (collection_id, position) en décalant les lignes. Une
     * adresse importée en attente de conversion (M12) le reste.
     *
     * @param  list<int>  $adresses
     */
    private function remplacerPages(Collection $collection, array $adresses): void
    {
        DB::transaction(function () use ($collection, $adresses) {
            $enAttente = CollectionPage::query()->where('collection_id', $collection->id)->where('a_convertir', true)->pluck('adresse_id')->all();

            CollectionPage::query()->where('collection_id', $collection->id)->delete();
            CollectionPage::query()->insert(array_map(
                fn (int $adresse, int $i) => [
                    'collection_id' => $collection->id,
                    'position' => $i + 1,
                    'adresse_id' => $adresse,
                    'a_convertir' => in_array($adresse, $enAttente, true),
                ],
                $adresses,
                array_keys($adresses),
            ));
            $collection->touch();
        });
    }

    /**
     * @return array<string, mixed>
     */
    private static function resume(Collection $collection, int $nombrePages): array
    {
        return [
            'id' => (string) $collection->id,
            'nom' => $collection->nom,
            'description' => $collection->description ?? '',
            'est_publique' => $collection->est_publique,
            'masquee' => $collection->masque_le !== null,
            'nombre_pages' => $nombrePages,
            'cree_le' => $collection->cree_le->toIso8601String(),
            'maj_le' => $collection->maj_le->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function detail(Collection $collection): array
    {
        $pages = $collection->pages()->with('adresse.bibliotheque')->get();

        return self::resume($collection->refresh(), $pages->count()) + [
            'pages' => $pages->map(fn (CollectionPage $page) => [
                'position' => $page->position,
                'bibliotheque' => $page->adresse->bibliotheque->identifiant,
                'adresse' => $page->adresse->ecriture(),
                'masquee' => $page->adresse->texte_banni_id !== null,
                'a_convertir' => $page->a_convertir,
            ])->all(),
        ];
    }
}
