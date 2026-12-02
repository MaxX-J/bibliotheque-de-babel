<?php

namespace App\Http\Controllers\App;

use App\Bibliotheque\PageDesignee;
use App\Bibliotheque\Validation;
use App\Exceptions\ErreurApi;
use App\Http\Controllers\Controller;
use App\Http\Requetes\Lecteur;
use App\Http\Requetes\Pagination;
use App\Http\Ressources\CollectionPubliqueRessource;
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
use Illuminate\Support\Str;

/**
 * Les liens courts : vers une page, un livre entier ou une collection, avec au besoin un
 * passage à surligner (V11, V12, règle 11). Tout le monde peut en créer, visiteurs compris.
 */
class LienCourtController extends Controller
{
    private const MESSAGES = [
        'cible.required' => 'La cible est obligatoire.',
        'cible.array' => 'La cible doit être un objet { type, … }.',
        'cible.type.required' => 'Le type de cible est obligatoire.',
        'cible.type.in' => 'Le type de cible doit être adresse ou collection.',
        'cible.adresse.required' => 'L\'adresse de la cible est obligatoire.',
        'cible.adresse.string' => 'L\'adresse doit être une chaîne de caractères.',
        'cible.bibliotheque.string' => 'La bibliothèque doit être un identifiant.',
        'cible.id.required' => 'L\'identifiant de la collection est obligatoire.',
        'cible.id.string' => 'L\'identifiant de la collection doit être une chaîne.',
        'passage.string' => 'Le passage doit être une chaîne de caractères ou null.',
        'passage.max' => 'Le passage fait au plus 3 200 caractères.',
        'expire_le.string' => 'expire_le doit être une date ISO 8601 ou null.',
    ];

    private const DATE_ISO = '/\A\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(:\d{2}(\.\d+)?)?(Z|[+-]\d{2}:\d{2})\z/';

    public function __construct(
        private readonly VerificationTextesBannis $verification,
        private readonly Moteur $moteur,
        private readonly ClientPair $pairs,
    ) {}

    /**
     * POST /app/liens-courts
     */
    public function store(Request $request): JsonResponse
    {
        $auteur = Lecteur::depuis($request);

        $donnees = $request->validate([
            'cible' => ['required', 'array'],
            'cible.type' => ['required', 'string', 'in:adresse,collection'],
            'cible.adresse' => ['required_if:cible.type,adresse', 'string'],
            'cible.bibliotheque' => ['nullable', 'string'],
            'cible.id' => ['required_if:cible.type,collection', 'string'],
            'passage' => ['nullable', 'string', 'max:3200'],
            'expire_le' => ['nullable', 'string'],
        ], self::MESSAGES);

        $expireLe = self::expiration($request->has('expire_le') ? $donnees['expire_le'] : null, $auteur);
        $passage = $donnees['passage'] ?? null;

        if ($donnees['cible']['type'] === 'collection') {
            if ($passage !== null) {
                throw self::passageRefuse('Un passage ne va qu\'avec une page.');
            }

            $cible = ['collection_id' => self::collection($donnees['cible']['id'], $auteur)->id];
        } else {
            $designee = PageDesignee::bibliotheque($donnees['cible']['bibliotheque'] ?? null);
            $valide = Validation::exigerCible($donnees['cible']['adresse']);

            if ($passage !== null) {
                $this->exigerPassage($passage, $valide, $designee);
            }

            $adresse = Adresse::enregistrer($designee, $valide);
            $cible = ['adresse_id' => $adresse->id];
        }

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

        return response()->json(self::versTableau($lien->refresh()), 201);
    }

    /**
     * GET /app/liens-courts/{slug} : résout le lien et compte une visite.
     */
    public function show(string $slug): JsonResponse
    {
        $lien = LienCourt::query()->with(['adresse.bibliotheque', 'collection'])->where('slug', $slug)->first();
        $introuvable = ErreurApi::introuvable('slug', 'Ce lien n\'existe pas ou n\'est plus disponible.');

        if ($lien === null || $lien->masque_le !== null) {
            throw $introuvable;
        }

        if ($lien->expire_le !== null && $lien->expire_le->isPast()) {
            throw ErreurApi::une('ERR_SHORT_LINK_EXPIRED', 'slug', 'Ce lien a expiré.', 410);
        }

        if ($lien->collection_id !== null) {
            $collection = $lien->collection;

            if (! $collection->est_publique || $collection->masque_le !== null) {
                throw $introuvable;
            }

            $cible = ['type' => 'collection', 'collection' => CollectionPubliqueRessource::detail($collection)];
        } else {
            if ($lien->adresse->texte_banni_id !== null) {
                throw $introuvable;
            }

            $valeur = $lien->adresse->valeur();
            $cible = self::cibleAdresse($lien->adresse) + [
                'adresse_a_ouvrir' => $valeur->estUnLivre()
                    ? "{$valeur}:1"
                    : (string) $valeur,
            ];
        }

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
            'elements' => $liens->map(self::versTableau(...))->all(),
        ]);
    }

    /**
     * DELETE /app/moi/liens-courts/{slug} : ses signalements partent avec lui (règle 13).
     */
    public function destroy(Request $request, string $slug): Response
    {
        $lien = LienCourt::query()->where('utilisateur_id', $request->user()->id)->where('slug', $slug)->first()
            ?? throw ErreurApi::introuvable('slug', 'Ce lien n\'existe pas.');

        $lien->delete();

        return response()->noContent();
    }

    /**
     * Sans compte, le lien expire obligatoirement : absent ou null vaut la durée maximale,
     * au-delà il est refusé. Un membre peut créer un lien sans expiration.
     */
    private static function expiration(?string $brut, ?Utilisateur $auteur): ?CarbonImmutable
    {
        $maximum = CarbonImmutable::now()->addDays(config('bibliotheque.duree_lien_visiteur_jours'));

        if ($brut === null) {
            return $auteur === null ? $maximum : null;
        }

        $refus = fn (string $message) => ErreurApi::une('ERR_INVALID_PARAMETER', 'expire_le', $message, 422);

        if (preg_match(self::DATE_ISO, $brut) !== 1) {
            throw $refus('expire_le doit être une date ISO 8601 avec fuseau, par exemple 2026-11-20T14:05:00+01:00.');
        }

        try {
            $date = CarbonImmutable::parse($brut);
        } catch (\Throwable) {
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
            $slug = Str::random(7);
        } while (LienCourt::query()->where('slug', $slug)->exists());

        return $slug;
    }

    /**
     * @return array{type: string, bibliotheque: string, adresse: string, niveau: string}
     */
    private static function cibleAdresse(Adresse $adresse): array
    {
        return [
            'type' => 'adresse',
            'bibliotheque' => $adresse->bibliotheque->identifiant,
            'adresse' => $adresse->ecriture(),
            'niveau' => $adresse->valeur()->niveau(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function versTableau(LienCourt $lien): array
    {
        return [
            'slug' => $lien->slug,
            'cible' => $lien->collection_id !== null
                ? ['type' => 'collection', 'id' => (string) $lien->collection_id]
                : self::cibleAdresse($lien->adresse),
            'passage' => $lien->passage,
            'visites' => $lien->visites,
            'expire_le' => $lien->expire_le?->toIso8601String(),
            'cree_le' => $lien->cree_le->toIso8601String(),
        ];
    }
}
