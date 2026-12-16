<?php

namespace App\Http\Controllers\Reseau;

use App\Bibliotheque\Validation;
use App\Exceptions\ErreurApi;
use App\Http\Controllers\Controller;
use App\Http\Requests\Reseau\LecturesRequest;
use App\Models\Bibliotheque;
use Babel\Moteur\Moteur;
use Illuminate\Http\JsonResponse;

/**
 * Lire des pages pour les autres bibliothèques (F1, B1). Une page est toujours lisible,
 * même si elle contient un texte banni : on ne masque jamais une page.
 */
class PageController extends Controller
{
    public function __construct(private readonly Moteur $moteur) {}

    /**
     * GET /pages/{adresse}
     */
    public function show(string $adresse): JsonResponse
    {
        // 422 au format du contrat si l'adresse est mal écrite ou désigne un livre.
        Validation::exigerPage($adresse);

        return response()->json([
            'bibliotheque' => Bibliotheque::locale()->identifiant,
            'adresse' => $adresse,
            // Le moteur calcule les 3 200 caractères de la page à partir de son adresse :
            // rien n'est stocké, la même adresse donne toujours le même texte.
            'texte' => $this->moteur->lire($adresse),
        ]);
    }

    /**
     * POST /lectures : jusqu'à 50 pages en un appel, dans l'ordre de la demande. Une adresse
     * refusée reçoit ses erreurs à sa place, sans empêcher les autres (statut 200).
     */
    public function lectures(LecturesRequest $request): JsonResponse
    {
        $elements = [];
        // Chaque adresse est traitée à part : une adresse fausse reçoit ses erreurs à sa
        // place dans la liste, et les autres sont quand même lues (pas de 422 globale).
        foreach ($request->validated('adresses') as $adresse) {
            try {
                Validation::exigerPage($adresse);
                $elements[] = ['adresse' => $adresse, 'texte' => $this->moteur->lire($adresse), 'erreurs' => null];
            } catch (ErreurApi $e) {
                $elements[] = ['adresse' => $adresse, 'texte' => null, 'erreurs' => $e->erreurs];
            }
        }

        return response()->json([
            'bibliotheque' => Bibliotheque::locale()->identifiant,
            'elements' => $elements,
        ]);
    }
}
