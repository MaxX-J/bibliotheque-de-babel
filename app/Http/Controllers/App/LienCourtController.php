<?php

namespace App\Http\Controllers\App;

use App\Bibliotheque\PageDesignee;
use App\Bibliotheque\Validation;
use App\Exceptions\ErreurApi;
use App\Http\Controllers\Controller;
use App\Http\Requests\App\CreerLienCourtRequest;
use App\Http\Requetes\Lecteur;
use App\Http\Requetes\Pagination;
use App\Http\Resources\CollectionPubliqueResource;
use App\Http\Resources\LienCourtResource;
use App\Models\Adresse;
use App\Models\Bibliotheque;
use App\Models\Collection;
use App\Models\LienCourt;
use App\Models\Utilisateur;
use App\Moderation\VerificationTextesBannis;
use App\Reseau\ClientPair;
use Babel\Moteur\Moteur;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

/**
 * Les liens courts : vers une page, un livre entier ou une collection, avec au besoin un
 * passage à surligner (V11, V12, règle 11). Tout le monde peut en créer, visiteurs compris.
 */
class LienCourtController extends Controller
{
    // Une date ISO 8601 AVEC fuseau horaire (Z ou +01:00) : sans fuseau, la date serait ambiguë.
    private const DATE_ISO = '/\A\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(:\d{2}(\.\d+)?)?(Z|[+-]\d{2}:\d{2})\z/';

    // Trois services injectés par Laravel : la vérification des textes bannis, le moteur
    // (pour lire une page locale) et le client des pairs (pour lire une page d'ailleurs).
    public function __construct(
        private readonly VerificationTextesBannis $verification,
        private readonly Moteur $moteur,
        private readonly ClientPair $pairs,
    ) {}

    /**
     * POST /app/liens-courts
     */
    public function store(CreerLienCourtRequest $request): JsonResponse
    {
        $auteur = Lecteur::depuis($request);
        $donnees = $request->validated();

        // has() distingue « champ absent » de « champ envoyé à null ».
        $expireLe = self::expiration($request->has('expire_le') ? $donnees['expire_le'] : null, $auteur);
        $passage = $donnees['passage'] ?? null;

        // Deux sortes de cible : une collection de chez nous, ou une adresse (page ou livre).
        if ($donnees['cible']['type'] === 'collection') {
            if ($passage !== null) {
                throw self::passageRefuse('Un passage ne va qu\'avec une page.');
            }

            $cible = ['collection_id' => self::collection($donnees['cible']['id'], $auteur)->id];
        } else {
            // La bibliothèque visée (la nôtre par défaut) et l'adresse validée selon le contrat.
            $designee = PageDesignee::bibliotheque($donnees['cible']['bibliotheque'] ?? null);
            $valide = Validation::exigerCible($donnees['cible']['adresse']);

            if ($passage !== null) {
                $this->exigerPassage($passage, $valide, $designee);
            }

            // La page ou le livre doit exister dans la table adresses pour qu'on y rattache le lien.
            $adresse = Adresse::enregistrer($designee, $valide);
            $cible = ['adresse_id' => $adresse->id];
        }

        // utilisateur_id vaut null pour un visiteur (lien anonyme, qui expire forcément).
        $lien = LienCourt::query()->create($cible + [
            'slug' => self::nouveauSlug(),
            'utilisateur_id' => $auteur?->id,
            'passage' => $passage,
            'expire_le' => $expireLe,
            'visites' => 0,
        ]);

        // Comme tout ce qui est publié, la page ou le livre visé est vérifié (livrable 3).
        if (isset($adresse)) {
            $this->verification->verifier($adresse);
        }

        return (new LienCourtResource($lien->refresh()))->response()->setStatusCode(201);
    }

    /**
     * GET /app/liens-courts/{slug} : résout le lien et compte une visite.
     */
    public function show(string $slug): JsonResponse
    {
        // with() charge la cible en même temps que le lien (pas de requête en plus ensuite).
        $lien = LienCourt::query()->with(['adresse.bibliotheque', 'collection'])->where('slug', $slug)->first();
        $introuvable = ErreurApi::introuvable('slug', 'Ce lien n\'existe pas ou n\'est plus disponible.');

        // Un lien masqué par un modérateur répond comme un lien inexistant.
        if ($lien === null || $lien->masque_le !== null) {
            throw $introuvable;
        }

        if ($lien->expire_le !== null && $lien->expire_le->isPast()) {
            // 410 Gone : le lien a existé mais n'est plus disponible (différent de 404).
            throw ErreurApi::une('ERR_SHORT_LINK_EXPIRED', 'slug', 'Ce lien a expiré.', 410);
        }

        if ($lien->collection_id !== null) {
            $collection = $lien->collection;

            if (! $collection->est_publique || $collection->masque_le !== null) {
                throw $introuvable;
            }

            $cible = ['type' => 'collection', 'collection' => (new CollectionPubliqueResource($collection->load('pagesMontrees.adresse.bibliotheque')))->resolve()];
        } else {
            // La page contient un texte banni appliqué : le lien ne mène plus nulle part.
            if ($lien->adresse->texte_banni_id !== null) {
                throw $introuvable;
            }

            $valeur = $lien->adresse->valeur();
            $cible = LienCourtResource::cibleAdresse($lien->adresse) + [
                'adresse_a_ouvrir' => $valeur->estUnLivre()
                    // Pour un livre, le front ouvre sa première page.
                    ? "{$valeur}:1"
                    : (string) $valeur,
            ];
        }

        // increment() : UPDATE liens_courts SET visites = visites + 1, en une requête atomique
        // (deux visites simultanées ne se perdent pas).
        $lien->increment('visites');

        return response()->json([
            'slug' => $lien->slug,
            'cible' => $cible,
            'passage' => $lien->passage,
            'expire_le' => $lien->expire_le?->toIso8601String(),
        ]);
    }

    /**
     * GET /app/moi/liens-courts : du plus récent au plus ancien, avec leurs visites.
     */
    public function mesLiens(Request $request): JsonResponse
    {
        $pagination = Pagination::depuis($request);
        $requete = LienCourt::query()->where('utilisateur_id', $request->user()->id);

        $liens = (clone $requete)
            ->with('adresse.bibliotheque')
            ->orderByDesc('cree_le')
            ->orderByDesc('id')
            ->offset($pagination->decalage())
            ->limit($pagination->taille)
            ->get();

        return response()->json([
            'lot' => $pagination->lot,
            'taille' => $pagination->taille,
            'total' => $requete->count(),
            'elements' => LienCourtResource::collection($liens),
        ]);
    }

    /**
     * DELETE /app/moi/liens-courts/{slug} : ses signalements partent avec lui (règle 13).
     */
    public function destroy(string $slug): Response
    {
        $lien = LienCourt::query()->where('slug', $slug)->first()
            ?? throw ErreurApi::introuvable('slug', 'Ce lien n\'existe pas.');

        // Le lien d'un autre membre, ou d'un visiteur, répond 404 (LienCourtPolicy).
        Gate::authorize('delete', $lien);
        $lien->delete();

        return response()->noContent();
    }

    /**
     * Sans compte, le lien expire obligatoirement : absent ou null vaut la durée maximale,
     * au-delà il est refusé. Un membre peut créer un lien sans expiration.
     */
    private static function expiration(?string $brut, ?Utilisateur $auteur): ?CarbonImmutable
    {
        // CarbonImmutable : chaque calcul renvoie une nouvelle date, l'objet d'origine ne change pas.
        $maximum = CarbonImmutable::now()->addDays(config('bibliotheque.duree_lien_visiteur_jours'));

        if ($brut === null) {
            return $auteur === null ? $maximum : null;
        }

        // Une petite fonction locale pour fabriquer la même erreur avec des messages différents.
        $refus = fn (string $message) => ErreurApi::une('ERR_INVALID_PARAMETER', 'expire_le', $message, 422);

        if (preg_match(self::DATE_ISO, $brut) !== 1) {
            throw $refus('expire_le doit être une date ISO 8601 avec fuseau, par exemple 2026-11-20T14:05:00+01:00.');
        }

        try {
            $date = CarbonImmutable::parse($brut);
        } catch (\Throwable) {
            // Throwable attrape tout (exceptions et erreurs) ; la variable est inutile, donc omise.
            throw $refus('expire_le n\'est pas une date valide.');
        }

        if ($date->isPast()) {
            throw $refus('La date d\'expiration doit être dans le futur.');
        }

        if ($auteur === null && $date->greaterThan($maximum)) {
            throw $refus('Sans compte, un lien expire au plus tard dans '.config('bibliotheque.duree_lien_visiteur_jours').' jours.');
        }

        return $date;
    }

    /**
     * Une collection publique et non masquée de cette bibliothèque, ou une collection de l'auteur.
     */
    private static function collection(string $id, ?Utilisateur $auteur): Collection
    {
        // On peut créer un lien vers une collection publique, ou vers sa propre collection privée.
        $collection = ctype_digit($id) ? Collection::query()->find($id) : null;
        $visible = $collection !== null && (
            ($collection->est_publique && $collection->masque_le === null)
            || ($auteur !== null && $collection->utilisateur_id === $auteur->id)
        );

        return $visible ? $collection : throw ErreurApi::introuvable('id', 'Cette collection n\'existe pas ou n\'est pas visible.');
    }

    /**
     * Le passage ne va qu'avec une page et doit y figurer (localiser, F4).
     */
    private function exigerPassage(string $passage, \App\Bibliotheque\Adresse $valide, Bibliotheque $bibliotheque): void
    {
        if ($valide->estUnLivre()) {
            throw self::passageRefuse('Un passage ne va qu\'avec une page, pas avec un livre.');
        }

        if ($passage === '') {
            throw self::passageRefuse('Le passage ne peut pas être vide (null pour ne rien surligner).');
        }

        $page = $bibliotheque->est_locale
            ? $this->moteur->lire((string) $valide)
            : $this->pairs->lirePage($bibliotheque, (string) $valide);

        // Le passage à surligner doit vraiment figurer dans le texte de la page.
        if (! str_contains($page, $passage)) {
            throw self::passageRefuse('Ce passage ne figure pas dans la page.');
        }
    }

    private static function passageRefuse(string $message): ErreurApi
    {
        return ErreurApi::une('ERR_INVALID_PARAMETER', 'passage', $message, 422);
    }

    private static function nouveauSlug(): string
    {
        do {
            // 7 caractères aléatoires (lettres et chiffres) ; on recommence dans le cas rarissime
            // où ce slug existe déjà. Une clé unique en base protège en plus.
            $slug = Str::random(7);
        } while (LienCourt::query()->where('slug', $slug)->exists());

        return $slug;
    }
}
