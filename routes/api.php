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
*/

// Porte réseau : ouverte en lecture, débit limité (B1 à B6).
Route::middleware('throttle:reseau')->group(function () {
    Route::get('/identite', IdentiteController::class);
    Route::get('/pages/{adresse}', [PageController::class, 'show']);
    Route::post('/lectures', [PageController::class, 'lectures']);
    Route::post('/recherches', RechercheController::class);
    Route::get('/collections', [DecouverteController::class, 'collections']);
    Route::get('/collections/{id}', [DecouverteController::class, 'collection']);
    Route::get('/pages-populaires', [DecouverteController::class, 'pagesPopulaires']);
    Route::get('/textes-bannis', TexteBanniController::class)->middleware([PasDeCache::class, JetonReseau::class]);
});

// Porte application : l'application web Angular. Déclarer /app/hasard avant les routes {adresse}.
Route::prefix('app')->group(function () {
    // Configuration et lecture, ouvertes aux visiteurs ; un jeton de membre est pris en compte.
    Route::middleware('throttle:application')->group(function () {
        Route::get('/infos', InfosController::class);
        Route::get('/hasard', [LectureController::class, 'hasard']);
        Route::get('/pages/{adresse}', [LectureController::class, 'page']);
        Route::get('/liens-courts/{slug}', [LienCourtController::class, 'show']);
        Route::post('/recherches', [RechercheAppController::class, 'chercher']);
        Route::get('/recherches-reseau/{identifiant}', [RechercheReseauController::class, 'etat']);
        Route::get('/bibliotheques', [BibliothequeController::class, 'index']);
        Route::get('/bibliotheques/{identifiant}/collections', [BibliothequeController::class, 'collections']);
        Route::get('/bibliotheques/{identifiant}/collections/{id}', [BibliothequeController::class, 'collection']);
        Route::get('/bibliotheques/{identifiant}/pages-populaires', [BibliothequeController::class, 'pagesPopulaires']);
    });

    // Actions sans compte : la limite de la porte réseau les protège (A10).
    Route::middleware('throttle:reseau')->group(function () {
        Route::post('/liens-courts', [LienCourtController::class, 'store']);
        Route::post('/signalements', [SignalementController::class, 'store']);
        Route::post('/recherches-reseau', [RechercheReseauController::class, 'lancer']);
    });

    // Comptes (V19, M1, M9, M10).
    Route::middleware('throttle:comptes')->group(function () {
        Route::post('/auth/inscription', [CompteController::class, 'inscription']);
        Route::post('/auth/connexion', [CompteController::class, 'connexion']);
    });

    // Routes « membre » : 401 sans jeton valide, 403 pour un compte suspendu.
    Route::middleware(['auth:sanctum', CompteActif::class])->group(function () {
        Route::post('/auth/deconnexion', [CompteController::class, 'deconnexion']);
        Route::get('/moi', [CompteController::class, 'moi']);
        Route::patch('/moi', [CompteController::class, 'modifier']);
        Route::delete('/moi', [CompteController::class, 'supprimer']);

        // Votes (M7).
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
        Route::post('/moi/collections/{id}/pages', [CollectionController::class, 'ajouterPage']);
        Route::put('/moi/collections/{id}/pages', [CollectionController::class, 'ordonnerPages']);
        Route::delete('/moi/collections/{id}/pages/{position}', [CollectionController::class, 'retirerPage']);

        // Liens courts et signalements du membre (V11, V18).
        Route::get('/moi/liens-courts', [LienCourtController::class, 'mesLiens']);
        Route::delete('/moi/liens-courts/{slug}', [LienCourtController::class, 'destroy']);
        Route::get('/moi/signalements', [SignalementController::class, 'mesSignalements']);

        // Historique des recherches (M8).
        Route::get('/moi/recherches', [RechercheAppController::class, 'historique']);
        Route::delete('/moi/recherches', [RechercheAppController::class, 'vider']);
        Route::delete('/moi/recherches/{id}', [RechercheAppController::class, 'effacer']);

        // Migration du compte (M11, M12).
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
