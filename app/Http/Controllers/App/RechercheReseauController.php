<?php

namespace App\Http\Controllers\App;

use App\Bibliotheque\Recherche;
use App\Exceptions\ErreurApi;
use App\Http\Controllers\Controller;
use App\Http\Requetes\Lecteur;
use App\Reseau\RechercheReseau;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * La recherche sur tout le réseau (V15). L'application web tire un identifiant, s'abonne au
 * canal recherche-reseau.{identifiant}, puis lance la recherche.
 */
class RechercheReseauController extends Controller
{
    private const UUID_V4 = '/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/';

    /**
     * POST /app/recherches-reseau : cherche chez nous, dépose une tâche par pair en ligne,
     * répond tout de suite (202).
     */
    public function lancer(Request $request, Recherche $recherche, RechercheReseau $reseau): JsonResponse
    {
        $identifiant = $request->input('identifiant');

        if (! is_string($identifiant) || preg_match(self::UUID_V4, $identifiant) !== 1) {
            throw ErreurApi::une('ERR_INVALID_PARAMETER', 'identifiant', 'L\'identifiant doit être un UUID v4 en minuscules.', 422);
        }

        $locale = $recherche->chercher($request->input('texte'), $request->input('mode'));
        $lancee = $reseau->lancer($identifiant, $locale);
        RechercheController::garder(Lecteur::depuis($request), $locale['texte_normalise'], $locale['mode'], 'reseau');

        return response()->json($lancee, 202);
    }

    /**
     * GET /app/recherches-reseau/{identifiant} : l'état et les résultats déjà arrivés.
     */
    public function etat(string $identifiant, RechercheReseau $reseau): JsonResponse
    {
        return response()->json(
            $reseau->etat($identifiant) ?? throw ErreurApi::introuvable('identifiant', 'Cette recherche n\'existe pas ou a expiré.'),
        );
    }
}
