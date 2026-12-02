<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Migration\ConversionAdresses;
use App\Migration\ExportCompte;
use App\Migration\ImportCompte;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Changer de bibliothèque en emportant ses données (M11, M12) : exporter ici, importer ailleurs.
 */
class MigrationCompteController extends Controller
{
    /**
     * GET /app/moi/export : le fichier babel-export/v1, à télécharger.
     */
    public function exporter(Request $request, ExportCompte $export): JsonResponse
    {
        return response()->json($export->exporter($request->user()), 200, [
            'Content-Disposition' => 'attachment; filename="'.ExportCompte::nomDeFichier().'"',
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * POST /app/moi/import : le fichier tel quel, en JSON. 202 : les données sont importées, la
     * conversion des adresses commence.
     */
    public function importer(Request $request, ImportCompte $import): JsonResponse
    {
        return response()->json($import->importer($request->user(), $request->getContent()), 202);
    }

    /**
     * GET /app/moi/import : combien d'adresses restent à convertir.
     */
    public function etat(Request $request): JsonResponse
    {
        return response()->json(ConversionAdresses::etat($request->user()->id));
    }
}
