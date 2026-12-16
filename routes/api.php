<?php

use App\Http\Controllers\App\AnnotationController;
use App\Http\Controllers\App\BibliothequeController;
use App\Http\Controllers\App\CollectionController;
use App\Http\Controllers\App\CompteController;
use App\Http\Controllers\App\InfosController;
use App\Http\Controllers\App\LectureController;
use App\Http\Controllers\App\LienCourtController;
use App\Http\Controllers\App\MarquePageController;
use App\Http\Controllers\App\MigrationCompteController;
use App\Http\Controllers\App\RechercheController as RechercheAppController;
use App\Http\Controllers\App\RechercheReseauController;
use App\Http\Controllers\App\SignalementController;
use App\Http\Controllers\App\VoteController;
use App\Http\Controllers\Reseau\DecouverteController;
use App\Http\Controllers\Reseau\IdentiteController;
use App\Http\Controllers\Reseau\PageController;
use App\Http\Controllers\Reseau\RechercheController;
use App\Http\Controllers\Reseau\TexteBanniController;
use App\Http\Middleware\CompteActif;
use App\Http\Middleware\JetonReseau;
use App\Http\Middleware\PasDeCache;
use Illuminate\Support\Facades\Route;

/*
| Toutes les routes de ce fichier sont servies sous /api/v1 (bootstrap/app.php).
| Ne jamais mettre de ->where('adresse', …) : une adresse mal écrite doit arriver
| jusqu'au contrôleur pour recevoir une erreur du contrat.
|
| L'API a deux « portes » :
| - la porte réseau (/api/v1/...) : ce que les AUTRES bibliothèques appellent chez nous ;
| - la porte application (/api/v1/app/...) : ce que NOTRE front Angular appelle.
|
| Chaque groupe applique ses middlewares une seule fois pour toutes ses routes :
| throttle (limite de débit), auth:sanctum (jeton obligatoire), CompteActif, etc.
| Une route [Controleur::class, 'methode'] appelle cette méthode ; une route
| Controleur::class seul appelle sa méthode __invoke() (contrôleur à une seule action).
*/

// Porte réseau : ouverte en lecture, débit limité (B1 à B6).
// throttle:reseau = nombre de requêtes par minute et par IP, réglable dans le back-office.
Route::middleware('throttle:reseau')->group(function () {
    // B6 : qui nous sommes (identifiant, nom, empreinte de la clé du moteur).
    Route::get('/identite', IdentiteController::class);
    // B1 : lire une page de notre bibliothèque à partir de son adresse.
    Route::get('/pages/{adresse}', [PageController::class, 'show']);
    // B1 : lire plusieurs pages en un seul appel (l'ordre des adresses est gardé).
    Route::post('/lectures', [PageController::class, 'lectures']);
    // B2 : chercher un texte chez nous ; c'est la route que les pairs appellent pendant LEUR recherche réseau.
    Route::post('/recherches', RechercheController::class);
    // B3 : nos collections publiques, puis le détail de l'une d'elles.
    Route::get('/collections', [DecouverteController::class, 'collections']);
    Route::get('/collections/{id}', [DecouverteController::class, 'collection']);
    // B4 : nos pages les plus populaires (votes, marque-pages, partages).
    Route::get('/pages-populaires', [DecouverteController::class, 'pagesPopulaires']);
    // B5 : nos textes bannis, réservés aux bibliothèques du réseau (jeton réseau obligatoire,
    // vérifié par JetonReseau) et jamais mis en cache par un proxy (PasDeCache).
    Route::get('/textes-bannis', TexteBanniController::class)->middleware([PasDeCache::class, JetonReseau::class]);
});

// Porte application : l'application web Angular. Déclarer /app/hasard avant les routes {adresse}.
Route::prefix('app')->group(function () {
    // Configuration et lecture, ouvertes aux visiteurs ; un jeton de membre est pris en compte.
    // throttle:application = limite plus large : un lecteur tourne les pages vite.
    Route::middleware('throttle:application')->group(function () {
        // La fiche de notre bibliothèque pour le front : limites, réglages, connexion Reverb.
        Route::get('/infos', InfosController::class);
        // Une page tirée au hasard.
        Route::get('/hasard', [LectureController::class, 'hasard']);
        // Lire une page (chez nous ou chez un pair), avec votes, marque-page et annotations.
        Route::get('/pages/{adresse}', [LectureController::class, 'page']);
        // Ouvrir un lien court : renvoie la page, le livre ou la collection désignés.
        Route::get('/liens-courts/{slug}', [LienCourtController::class, 'show']);
        // Chercher un texte dans notre bibliothèque (recherche locale).
        Route::post('/recherches', [RechercheAppController::class, 'chercher']);
        // L'état d'une recherche réseau : secours si le WebSocket n'est pas disponible.
        Route::get('/recherches-reseau/{identifiant}', [RechercheReseauController::class, 'etat']);
        // Les bibliothèques du réseau, et ce qu'on peut découvrir chez chacune.
        Route::get('/bibliotheques', [BibliothequeController::class, 'index']);
        Route::get('/bibliotheques/{identifiant}/collections', [BibliothequeController::class, 'collections']);
        Route::get('/bibliotheques/{identifiant}/collections/{id}', [BibliothequeController::class, 'collection']);
        Route::get('/bibliotheques/{identifiant}/pages-populaires', [BibliothequeController::class, 'pagesPopulaires']);
    });

    // Actions sans compte : la limite de la porte réseau les protège (A10).
    // Elles écrivent en base ou interrogent tout le réseau : on les limite plus fort.
    Route::middleware('throttle:reseau')->group(function () {
        // Créer un lien court (un visiteur peut le faire).
        Route::post('/liens-courts', [LienCourtController::class, 'store']);
        // Signaler une annotation, une collection ou un lien court.
        Route::post('/signalements', [SignalementController::class, 'store']);
        // Lancer une recherche sur tout le réseau : répond 202, les résultats arrivent par Reverb.
        Route::post('/recherches-reseau', [RechercheReseauController::class, 'lancer']);
    });

    // Comptes (V19, M1, M9, M10).
    // throttle:comptes = 10 essais par minute et par IP, contre les essais de mots de passe en rafale.
    Route::middleware('throttle:comptes')->group(function () {
        Route::post('/auth/inscription', [CompteController::class, 'inscription']);
        Route::post('/auth/connexion', [CompteController::class, 'connexion']);
    });

    // Routes « membre » : 401 sans jeton valide, 403 pour un compte suspendu.
    // auth:sanctum lit l'en-tête Authorization: Bearer <jeton> et charge le membre ;
    // CompteActif refuse ensuite un compte suspendu, même avec un jeton encore valide.
    Route::middleware(['auth:sanctum', CompteActif::class])->group(function () {
        // Fermer la session en cours (supprime seulement ce jeton).
        Route::post('/auth/deconnexion', [CompteController::class, 'deconnexion']);
        // Mon profil : le lire, le modifier (PATCH = seulement les champs envoyés), le supprimer.
        Route::get('/moi', [CompteController::class, 'moi']);
        Route::patch('/moi', [CompteController::class, 'modifier']);
        Route::delete('/moi', [CompteController::class, 'supprimer']);

        // Votes (M7).
        // PUT : poser mon vote (+1 ou -1) en remplaçant l'ancien ; le renvoyer ne crée pas de doublon.
        Route::put('/pages/{adresse}/vote', [VoteController::class, 'voter']);
        Route::delete('/pages/{adresse}/vote', [VoteController::class, 'retirer']);
        Route::get('/moi/votes', [VoteController::class, 'mesVotes']);

        // Marque-pages (M2, M3, M13).
        Route::get('/moi/marque-pages', [MarquePageController::class, 'index']);
        Route::post('/moi/marque-pages', [MarquePageController::class, 'store']);
        Route::patch('/moi/marque-pages/{id}', [MarquePageController::class, 'update']);
        Route::delete('/moi/marque-pages/{id}', [MarquePageController::class, 'destroy']);

        // Collections (M4, M5, M13).
        Route::get('/moi/collections', [CollectionController::class, 'index']);
        Route::post('/moi/collections', [CollectionController::class, 'store']);
        Route::get('/moi/collections/{id}', [CollectionController::class, 'show']);
        Route::patch('/moi/collections/{id}', [CollectionController::class, 'update']);
        Route::delete('/moi/collections/{id}', [CollectionController::class, 'destroy']);
        // Les pages d'une collection : en ajouter une, remplacer toute la liste (PUT, nouvel ordre),
        // en retirer une par sa position.
        Route::post('/moi/collections/{id}/pages', [CollectionController::class, 'ajouterPage']);
        Route::put('/moi/collections/{id}/pages', [CollectionController::class, 'ordonnerPages']);
        Route::delete('/moi/collections/{id}/pages/{position}', [CollectionController::class, 'retirerPage']);

        // Liens courts et signalements du membre (V11, V18).
        Route::get('/moi/liens-courts', [LienCourtController::class, 'mesLiens']);
        Route::delete('/moi/liens-courts/{slug}', [LienCourtController::class, 'destroy']);
        Route::get('/moi/signalements', [SignalementController::class, 'mesSignalements']);

        // Historique des recherches (M8) : le lire, le vider, ou effacer une recherche.
        Route::get('/moi/recherches', [RechercheAppController::class, 'historique']);
        Route::delete('/moi/recherches', [RechercheAppController::class, 'vider']);
        Route::delete('/moi/recherches/{id}', [RechercheAppController::class, 'effacer']);

        // Migration du compte (M11, M12) : exporter mon compte en fichier, l'importer dans
        // une autre bibliothèque, puis suivre la conversion des adresses importées.
        Route::get('/moi/export', [MigrationCompteController::class, 'exporter']);
        Route::post('/moi/import', [MigrationCompteController::class, 'importer']);
        Route::get('/moi/import', [MigrationCompteController::class, 'etat']);

        // Annotations (M6).
        Route::get('/moi/annotations', [AnnotationController::class, 'index']);
        Route::post('/moi/annotations', [AnnotationController::class, 'store']);
        Route::patch('/moi/annotations/{id}', [AnnotationController::class, 'update']);
        Route::delete('/moi/annotations/{id}', [AnnotationController::class, 'destroy']);
    });
});
