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
 *
 * Le contrôleur reste court : le travail est dans App\Reseau\RechercheReseau (l'état en
 * cache, une tâche par pair) et dans le job App\Jobs\InterrogerPair.
 */
class RechercheReseauController extends Controller
{
    /** Un UUID version 4 en minuscules, par exemple 3f2c8a1e-6b7d-4c1a-9e2f-0a1b2c3d4e5f. */
    private const UUID_V4 = '/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/';

    /**
     * POST /app/recherches-reseau : cherche chez nous, dépose une tâche par pair en ligne,
     * répond tout de suite (202).
     *
     * Recherche et RechercheReseau sont fournis par Laravel (injection de dépendances).
     */
    public function lancer(Request $request, Recherche $recherche, RechercheReseau $reseau): JsonResponse
    {
        // 1. L'identifiant est choisi par le front : il doit connaître le nom du canal
        //    WebSocket AVANT de lancer la recherche, pour ne rater aucun résultat.
        $identifiant = $request->input('identifiant');

        if (! is_string($identifiant) || preg_match(self::UUID_V4, $identifiant) !== 1) {
            throw ErreurApi::une('ERR_INVALID_PARAMETER', 'identifiant', 'L\'identifiant doit être un UUID v4 en minuscules.', 422);
        }

        // 2. On cherche d'abord chez nous, avec le moteur (texte vide, mode inconnu : 422).
        $locale = $recherche->chercher($request->input('texte'), $request->input('mode'));
        // 3. On met l'état en cache et on dépose une tâche par pair en ligne (409 si
        //    l'identifiant a déjà servi).
        $lancee = $reseau->lancer($identifiant, $locale);
        // 4. Si un membre est connecté, la recherche va dans son historique (M8).
        RechercheController::garder(Lecteur::depuis($request), $locale['texte_normalise'], $locale['mode'], 'reseau');

        // 5. 202 Accepted : la demande est acceptée, le travail continue en arrière-plan.
        //    Les résultats des pairs arriveront par le WebSocket (Reverb).
        return response()->json($lancee, 202);
    }

    /**
     * GET /app/recherches-reseau/{identifiant} : l'état et les résultats déjà arrivés.
     *
     * Le secours du WebSocket : le front peut interroger cette route (toutes les 500 ms
     * au plus) si la connexion temps réel n'est pas disponible.
     */
    public function etat(string $identifiant, RechercheReseau $reseau): JsonResponse
    {
        // ?? throw : si etat() renvoie null (recherche inconnue ou expirée du cache), 404.
        return response()->json(
            $reseau->etat($identifiant) ?? throw ErreurApi::introuvable('identifiant', 'Cette recherche n\'existe pas ou a expiré.'),
        );
    }
}
