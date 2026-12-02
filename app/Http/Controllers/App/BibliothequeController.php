<?php

namespace App\Http\Controllers\App;

use App\Exceptions\ErreurApi;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Reseau\DecouverteController;
use App\Http\Requetes\Pagination;
use App\Models\Bibliotheque;
use App\Moderation\FiltreTextesBannis;
use App\Reseau\ClientPair;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Les bibliothèques du réseau pour l'application web (V13, V16, V21, A9 vue publique).
 * Pour une autre bibliothèque, notre serveur lit chez elle ce que ses membres ont publié, le
 * vérifie contre le contrat et retire les pages qui contiennent un de nos textes bannis
 * appliqués. Rien n'est enregistré.
 */
class BibliothequeController extends Controller
{
    public function __construct(
        private readonly ClientPair $pairs,
        private readonly FiltreTextesBannis $filtre,
    ) {}

    /**
     * GET /app/bibliotheques : la locale en premier, puis les pairs. Aucun appel réseau.
     */
    public function index(): JsonResponse
    {
        $bibliotheques = Bibliotheque::query()->orderByDesc('est_locale')->orderBy('identifiant')->get();

        return response()->json([
            'elements' => $bibliotheques->map(fn (Bibliotheque $b) => [
                'identifiant' => $b->identifiant,
                'nom' => mb_substr($b->nom, 0, 100),
                'description' => mb_substr($b->description ?? '', 0, 1000),
                'est_locale' => $b->est_locale,
                // La bibliothèque locale est toujours en ligne.
                'etat' => $b->est_locale ? 'en_ligne' : $b->etat,
                'dernier_contact_le' => $b->dernier_contact_le?->toIso8601String(),
                'cle_changee_le' => $b->cle_changee_le?->toIso8601String(),
                'application_web' => $b->est_locale ? config('bibliotheque.application_web') : null,
            ])->all(),
        ]);
    }

    /**
     * GET /app/bibliotheques/{identifiant}/collections
     */
    public function collections(Request $request, string $identifiant): JsonResponse
    {
        $pagination = Pagination::depuis($request);
        $bibliotheque = self::bibliotheque($identifiant);

        if ($bibliotheque->est_locale) {
            return app(DecouverteController::class)->collections($request);
        }

        return response()->json($this->pairs->decouvrir($bibliotheque, '/collections', 'ListeCollections', [
            'lot' => $pagination->lot,
            'taille' => $pagination->taille,
        ]));
    }

    /**
     * GET /app/bibliotheques/{identifiant}/collections/{id} : pages filtrées.
     */
    public function collection(string $identifiant, string $id): JsonResponse
    {
        $bibliotheque = self::bibliotheque($identifiant);

        if ($bibliotheque->est_locale) {
            return app(DecouverteController::class)->collection($id);
        }

        // L'identifiant d'une collection d'ailleurs est opaque, mais il doit rester un segment d'URL sûr.
        $collection = preg_match('/\A[A-Za-z0-9_-]{1,64}\z/', $id) === 1
            ? $this->pairs->decouvrir($bibliotheque, '/collections/'.$id, 'Collection')
            : null;

        if ($collection === null) {
            throw ErreurApi::introuvable('id', 'Cette ressource n\'existe pas ou n\'est pas visible.');
        }

        $collection['pages'] = $this->filtre->filtrer($collection['pages']);
        $collection['nombre_pages'] = count($collection['pages']);

        return response()->json($collection);
    }

    /**
     * GET /app/bibliotheques/{identifiant}/pages-populaires : pages filtrées.
     */
    public function pagesPopulaires(Request $request, string $identifiant): JsonResponse
    {
        $taille = Pagination::taille($request);
        $bibliotheque = self::bibliotheque($identifiant);

        if ($bibliotheque->est_locale) {
            return app(DecouverteController::class)->pagesPopulaires($request);
        }

        $populaires = $this->pairs->decouvrir($bibliotheque, '/pages-populaires', 'ListePagesPopulaires', ['taille' => $taille]);

        return response()->json(['elements' => $this->filtre->filtrer($populaires['elements'] ?? [])]);
    }

    private static function bibliotheque(string $identifiant): Bibliotheque
    {
        return Bibliotheque::query()->where('identifiant', $identifiant)->first()
            ?? throw ErreurApi::une('ERR_UNKNOWN_LIBRARY', 'identifiant', 'Cette bibliothèque ne fait pas partie du réseau.', 404);
    }
}
