<?php

namespace App\Http\Controllers\App;

use App\Bibliotheque\Hasard;
use App\Bibliotheque\PageDesignee;
use App\Bibliotheque\Popularite;
use App\Http\Controllers\Controller;
use App\Http\Requetes\Lecteur;
use App\Http\Resources\AnnotationResource;
use App\Models\ActiviteJour;
use App\Models\Adresse;
use App\Models\Annotation;
use App\Models\Bibliotheque;
use App\Models\MarquePage;
use App\Models\Utilisateur;
use App\Models\Vote;
use App\Reseau\ClientPair;
use Babel\Moteur\Moteur;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Lire une page d'ici ou d'ailleurs, avec ce que nos membres y ont laissé ; page au hasard
 * (V1, V9, V14, V16, M13). Ouvert aux visiteurs ; un jeton de membre est pris en compte.
 */
class LectureController extends Controller
{
    /**
     * GET /app/hasard : une page de la bibliothèque locale, tirée uniformément (F7, V9).
     */
    public function hasard(): JsonResponse
    {
        return response()->json([
            'bibliotheque' => Bibliotheque::locale()->identifiant,
            // (string) : l'objet Adresse se transforme en texte « hexagone-w1-s2-v3:4 ».
            'adresse' => (string) Hasard::auHasard(),
        ]);
    }

    /**
     * GET /app/pages/{adresse}?bibliotheque=… : le texte de la page et son contexte.
     *
     * L'adresse est contrôlée avant tout appel réseau. Une page d'ailleurs est lue chez sa
     * bibliothèque par notre serveur, jamais par l'application web.
     */
    public function page(Request $request, string $adresse, Moteur $moteur, ClientPair $pairs): JsonResponse
    {
        // Valide l'adresse (422, ou 404 hors limites) et trouve la bibliothèque visée (404 si inconnue).
        $page = PageDesignee::depuis($adresse, $request->query('bibliotheque'));
        $bibliotheque = $page->bibliotheque;
        // Le membre si un jeton valide est envoyé, sinon null (visiteur). La route n'a pas
        // auth:sanctum : un visiteur peut lire, un membre voit en plus son vote et ses annotations.
        $lecteur = Lecteur::depuis($request);

        // Chez nous : le moteur calcule le texte à partir de l'adresse (rien n'est stocké).
        // Chez un pair : ClientPair l'appelle en HTTP (GET /api/v1/pages/{adresse}).
        $texte = $bibliotheque->est_locale ? $moteur->lire($adresse) : $pairs->lirePage($bibliotheque, $adresse);
        // +1 dans les statistiques du jour (tableau de bord du back-office).
        ActiviteJour::compter('pages_lues');

        // La ligne de la table adresses si quelqu'un a déjà voté, annoté… sur cette page.
        // null sinon : on ne crée pas de ligne juste parce qu'une page est lue.
        $enregistree = $page->trouver();

        return response()->json([
            'bibliotheque' => $bibliotheque->identifiant,
            'adresse' => $adresse,
            // L'adresse du livre qui contient la page (sans le « :numéro de page »).
            'adresse_livre' => (string) $page->adresse->livre(),
            'texte' => $texte,
            'score' => Popularite::scoreDe($enregistree),
            'mon_vote' => self::monVote($enregistree, $lecteur),
            'marque_page' => self::monMarquePage($enregistree, $lecteur),
            'annotations' => self::annotations($enregistree, $lecteur),
        ]);
    }

    /** Le vote du lecteur sur cette page : 1, -1, ou null (visiteur, ou pas de vote). */
    private static function monVote(?Adresse $adresse, ?Utilisateur $lecteur): ?int
    {
        if ($adresse === null || $lecteur === null) {
            return null;
        }

        // value('valeur') : lit une seule colonne de la première ligne (ou null).
        return Vote::query()->where('adresse_id', $adresse->id)->where('utilisateur_id', $lecteur->id)->value('valeur');
    }

    /**
     * @return array{id: string, titre: string|null}|null
     */
    private static function monMarquePage(?Adresse $adresse, ?Utilisateur $lecteur): ?array
    {
        if ($adresse === null || $lecteur === null) {
            return null;
        }

        $marquePage = MarquePage::query()->where('adresse_id', $adresse->id)->where('utilisateur_id', $lecteur->id)->first();

        // Les identifiants sortent en texte, comme le demande le contrat.
        return $marquePage === null ? null : ['id' => (string) $marquePage->id, 'titre' => $marquePage->titre];
    }

    /**
     * Les annotations publiques non masquées, et toutes celles du lecteur, de la plus
     * récente à la plus ancienne. Sur une page qui contient un texte banni appliqué, les
     * annotations publiques ne sont plus montrées aux autres (règle 18).
     *
     * @return array<int, mixed>
     */
    private static function annotations(?Adresse $adresse, ?Utilisateur $lecteur): array
    {
        if ($adresse === null) {
            return [];
        }

        return Annotation::query()
            ->with(['adresse.bibliotheque', 'utilisateur'])
            ->where('adresse_id', $adresse->id)
            // Un where avec une fonction = des parenthèses en SQL :
            // WHERE adresse_id = ? AND ( (publique ET pas masquée) OR (à moi) OR 1 = 0 )
            ->where(function (Builder $visibles) use ($adresse, $lecteur) {
                // Les annotations publiques, seulement si la page n'est pas bannie et
                // si un modérateur ne les a pas masquées.
                if ($adresse->texte_banni_id === null) {
                    $visibles->orWhere(fn (Builder $publiques) => $publiques->where('est_publique', true)->whereNull('masque_le'));
                }
                // Le lecteur voit toujours les siennes, même privées ou masquées.
                if ($lecteur !== null) {
                    $visibles->orWhere('utilisateur_id', $lecteur->id);
                }
                // Condition toujours fausse : si aucune des deux branches ne s'applique
                // (page bannie et visiteur), les parenthèses ne sont pas vides et rien ne sort.
                $visibles->orWhereRaw('1 = 0');
            })
            ->orderByDesc('cree_le')
            ->orderByDesc('id')
            ->get()
            // Chaque annotation passe par AnnotationResource, puis resolve() donne un tableau PHP.
            ->toResourceCollection(AnnotationResource::class)
            ->resolve();
    }
}
