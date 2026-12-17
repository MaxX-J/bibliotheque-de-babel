<?php

namespace App\Http\Controllers\App;

use App\Bibliotheque\Adresse;
use App\Bibliotheque\Reglages;
use App\Http\Controllers\Controller;
use App\Http\Requetes\Pagination;
use App\Models\Bibliotheque;
use Babel\Moteur\Moteur;
use Illuminate\Http\JsonResponse;

/**
 * GET /app/infos : tout ce dont l'application web a besoin au démarrage (V19, V20, A8).
 *
 * Contrôleur « invocable » : une seule action, la méthode __invoke(). La route s'écrit
 * alors Route::get('/infos', InfosController::class) sans nom de méthode.
 */
class InfosController extends Controller
{
    /**
     * Le moteur est injecté par Laravel (injection de dépendances) : on ne fait jamais
     * « new Moteur », son paquet le déclare en singleton avec notre clé.
     */
    public function __invoke(Moteur $moteur): JsonResponse
    {
        // Notre bibliothèque : la seule ligne de la table bibliotheques avec est_locale à vrai.
        $locale = Bibliotheque::locale();
        // Les paramètres de connexion à Reverb, lus dans config/bibliotheque.php (donc dans .env).
        $tempsReel = config('bibliotheque.temps_reel');

        return response()->json([
            // Qui nous sommes.
            'identifiant' => $locale->identifiant,
            'nom' => $locale->nom,
            'description' => $locale->description ?? '',
            // L'empreinte de la clé du moteur : elle identifie notre rangement des pages,
            // sans jamais révéler la clé elle-même.
            'empreinte_cle' => $moteur->empreinte(),
            'algorithme' => Moteur::ALGORITHME,
            'contrat' => config('bibliotheque.contrat'),
            'application_web' => config('bibliotheque.application_web'),
            // Réglage modifiable par l'administrateur dans le back-office.
            'inscriptions_ouvertes' => Reglages::inscriptionsOuvertes(),
            // Les constantes de la bibliothèque, pour que le front valide les adresses lui-même.
            'constantes' => [
                'alphabet' => Moteur::ALPHABET,
                'longueur_page' => Moteur::LONGUEUR_PAGE,
                'murs' => Moteur::MURS,
                'etageres' => Moteur::ETAGERES,
                'volumes' => Moteur::VOLUMES,
                'pages' => Moteur::PAGES,
                'longueur_max_hexagone' => Moteur::LONGUEUR_MAX_HEXAGONE,
                // Le plus grand numéro d'hexagone : un nombre géant, calculé avec GMP et
                // écrit en base 36 (chiffres et lettres), comme dans les adresses.
                'dernier_hexagone' => gmp_strval(Adresse::dernierHexagone(), 36),
            ],
            // Les limites que nos FormRequest appliquent : le front peut les afficher
            // et les vérifier avant d'envoyer.
            'limites' => [
                'taille_lot_max' => Pagination::TAILLE_MAX,
                'annotation_max' => 2000,
                'motif_signalement_max' => 500,
                'nom_collection_max' => 100,
                'description_collection_max' => 1000,
                'pseudo_max' => 30,
                'mot_de_passe_min' => 8,
                'duree_lien_visiteur_jours' => config('bibliotheque.duree_lien_visiteur_jours'),
                'import_max_octets' => 10 * 1024 * 1024,
            ],
            // Le délai maximum accordé à un pair pendant une recherche réseau (2 000 ms).
            'reseau' => [
                'delai_pair_ms' => config('bibliotheque.delai_pair_ms'),
            ],
            // Comment se connecter au WebSocket (Reverb). null si Reverb n'est pas configuré :
            // le front se rabat alors sur GET /app/recherches-reseau/{identifiant}.
            // La clé est publique ; le secret Reverb, lui, ne quitte jamais le serveur.
            'temps_reel' => $tempsReel['cle'] === null ? null : [
                'protocole' => 'pusher',
                'cle' => $tempsReel['cle'],
                'hote' => $tempsReel['hote'],
                'port' => $tempsReel['port'],
                'tls' => $tempsReel['tls'],
            ],
        ]);
    }
}
