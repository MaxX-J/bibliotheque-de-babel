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
use App\Http\Resources\CollectionResource;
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
    // Le service qui vérifie les pages publiées contre les textes bannis, injecté par Laravel.
    public function __construct(private readonly VerificationTextesBannis $verification) {}

    /**
     * GET /app/moi/collections : publiques et privées, de la plus récemment modifiée à la plus ancienne.
     */
    public function index(Request $request): JsonResponse
    {
        $pagination = Pagination::depuis($request);
        $requete = $this->mesCollections($request);

        $collections = (clone $requete)
            // withCount : ajoute pages_count (le nombre de pages) en une sous-requête SQL,
            // sans charger les pages elles-mêmes.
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
            'elements' => CollectionResource::collection($collections),
        ]);
    }

    /**
     * POST /app/moi/collections : une collection vide, privée par défaut.
     */
    public function store(CreerCollectionRequest $request): JsonResponse
    {
        $donnees = $request->validated();

        // Créée par la relation : utilisateur_id est celui du membre connecté.
        // ?? : valeurs par défaut si le champ n'est pas envoyé (privée par défaut).
        $collection = $request->user()->collections()->create([
            'nom' => $donnees['nom'],
            'description' => $donnees['description'] ?? null,
            'est_publique' => $donnees['est_publique'] ?? false,
        ]);

        return $this->detail($collection)->response()->setStatusCode(201);
    }

    /**
     * GET /app/moi/collections/{id}
     */
    public function show(string $id): JsonResponse
    {
        // trouver() : 404 si elle n'existe pas ou n'est pas au membre (Policy 'view').
        return $this->detail($this->trouver($id, 'view'))->response();
    }

    /**
     * PATCH /app/moi/collections/{id} : seuls les champs envoyés changent. Rendre une
     * collection publique publie ses pages : elles sont vérifiées contre les textes bannis.
     */
    public function update(ModifierCollectionRequest $request): JsonResponse
    {
        $collection = $request->collection();
        $donnees = $request->validated();

        // On note AVANT la mise à jour si la collection passe de privée à publique.
        $devientPublique = ($donnees['est_publique'] ?? false) && ! $collection->est_publique;
        $collection->update($donnees);

        if ($devientPublique) {
            // Rendre la collection publique publie toutes ses pages : on les vérifie une par une.
            $collection->pages()->with('adresse.bibliotheque')->get()
                ->each(fn (CollectionPage $page) => $this->verification->verifier($page->adresse));
        }

        return $this->detail($collection)->response();
    }

    /**
     * DELETE /app/moi/collections/{id} : ses pages, liens courts et signalements partent avec elle.
     */
    public function destroy(string $id): Response
    {
        // Ses pages, liens courts et signalements sont supprimés par la base (cascadeOnDelete).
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

        // pluck : seulement la colonne adresse_id, dans l'ordre des positions.
        // On travaille sur un simple tableau PHP d'ids, puis on réécrit tout.
        $adresses = $collection->pages()->pluck('adresse_id')->map(fn ($id): int => (int) $id)->all();
        // Sans position, la page va à la fin.
        $position = $donnees['position'] ?? count($adresses) + 1;

        if ($position > count($adresses) + 1) {
            throw ErreurApi::une('ERR_INVALID_PARAMETER', 'position', 'La position dépasse la fin de la collection.', 422);
        }

        $adresse = PageDesignee::depuis($donnees['adresse'], $donnees['bibliotheque'] ?? null)->enregistrer();
        // array_splice avec 0 : insère l'id à cet endroit, les suivants sont décalés.
        array_splice($adresses, $position - 1, 0, [$adresse->id]);
        $this->remplacerPages($collection, $adresses);

        if ($collection->est_publique) {
            $this->verification->verifier($adresse);
        }

        return $this->detail($collection)->response();
    }

    /**
     * PUT /app/moi/collections/{id}/pages : remplace la liste par celle envoyée, dans cet
     * ordre (glisser-déposer). Toutes les erreurs d'adresse sont renvoyées d'un coup.
     */
    public function ordonnerPages(OrdonnerPagesRequest $request): JsonResponse
    {
        $collection = $request->collection();
        $donnees = $request->validated();

        // On valide TOUTES les adresses avant d'écrire quoi que ce soit, et on renvoie
        // toutes les erreurs d'un coup, avec le champ précis (pages.2.adresse par exemple).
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

        // Une seule réponse 422 qui liste chaque adresse fausse.
        if ($erreurs !== []) {
            throw ErreurApi::depuisListe($erreurs);
        }

        // Les pages déjà présentes avant : seules les nouvelles seront vérifiées.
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

        return $this->detail($collection)->response();
    }

    /**
     * DELETE /app/moi/collections/{id}/pages/{position} : les suivantes remontent d'un rang.
     */
    public function retirerPage(string $id, string $position): JsonResponse
    {
        $collection = $this->trouver($id, 'update');
        $adresses = $collection->pages()->pluck('adresse_id')->map(fn ($id): int => (int) $id)->all();

        if (! ctype_digit($position) || (int) $position < 1 || (int) $position > count($adresses)) {
            throw ErreurApi::introuvable('position', 'Il n\'y a pas de page à cette position.');
        }

        // array_splice avec 1 : retire un élément, les suivants remontent.
        array_splice($adresses, (int) $position - 1, 1);
        $this->remplacerPages($collection, $adresses);

        return $this->detail($collection)->response();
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
        // 404 si l'id n'existe pas, puis la Policy : 404 aussi si elle est à un autre membre.
        $collection = Collection::trouverOuEchouer($id, 'Cette collection n\'existe pas.');
        Gate::authorize($action, $collection);

        return $collection;
    }

    /**
     * Réécrit les pages de la collection, positions renumérotées à partir de 1, sans trou.
     * Réécrire évite de violer la clé (collection_id, position) en décalant les lignes. Une
     * adresse importée en attente de conversion (M12) le reste.
     *
     * @param  array<int, int>  $adresses  dans l'ordre voulu
     */
    private function remplacerPages(Collection $collection, array $adresses): void
    {
        // Transaction : supprimer puis réinsérer se fait en entier ou pas du tout.
        // Si l'insertion échoue, les anciennes pages reviennent (rollback).
        DB::transaction(function () use ($collection, $adresses) {
            $enAttente = CollectionPage::query()->where('collection_id', $collection->id)->where('a_convertir', true)->pluck('adresse_id')->all();

            // Un DELETE puis un seul INSERT de toutes les lignes (pas une requête par page).
            CollectionPage::query()->where('collection_id', $collection->id)->delete();
            CollectionPage::query()->insert(array_map(
                fn (int $adresse, int $i) => [
                    'collection_id' => $collection->id,
                    'position' => $i + 1,
                    'adresse_id' => $adresse,
                    'a_convertir' => in_array($adresse, $enAttente, true),
                ],
                array_values($adresses),
                array_keys(array_values($adresses)),
            ));
            // touch() met maj_le à maintenant : la collection remonte en tête de liste.
            $collection->touch();
        });
    }

    /**
     * La collection relue, avec ses pages dans l'ordre (vue de l'auteur).
     */
    private function detail(Collection $collection): CollectionResource
    {
        return new CollectionResource($collection->refresh()->load('pages.adresse.bibliotheque'));
    }
}
