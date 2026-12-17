<?php

namespace App\Migration;

use App\Bibliotheque\Validation;
use App\Exceptions\ErreurApi;
use App\Models\Adresse;
use App\Models\Annotation;
use App\Models\Bibliotheque;
use App\Models\CollectionPage;
use App\Models\MarquePage;
use App\Reseau\ClientPair;
use Babel\Moteur\Moteur;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Convertir les adresses importées (M12, règle 20, livrable 4 étape 4) : la page est lue
 * dans sa bibliothèque d'origine, puis retrouvée ici avec chercher en mode page. Ensuite plus
 * rien ne dépend de l'ancienne bibliothèque. Tant qu'elle ne répond pas, l'adresse garde son
 * origine, et la conversion est retentée plus tard.
 */
// Convertir une adresse d'une autre bibliothèque en adresse de chez nous : on lit le
// texte de la page chez son origine, puis notre moteur cherche ce même texte en mode
// « page ». Même texte = même page, mais une autre adresse (chaque bibliothèque a sa clé).
final class ConversionAdresses
{
    public function __construct(
        private readonly ClientPair $pairs,
        private readonly Moteur $moteur,
    ) {}

    /**
     * @param  int|null  $utilisateurId  un membre, ou tous ceux qui ont des adresses à convertir
     * @return int le nombre d'adresses converties
     */
    public function convertir(?int $utilisateurId = null): int
    {
        $aConvertir = self::aConvertir($utilisateurId);
        $locale = Bibliotheque::locale();
        $converties = 0;

        // Regroupées par bibliothèque d'origine : toutes ses pages lues en un seul appel par lot de 50.
        foreach (Adresse::query()->with('bibliotheque')->whereIn('id', $aConvertir)->get()->groupBy('bibliotheque_id') as $adresses) {
            $origine = $adresses->first()->bibliotheque;

            // Une bibliothèque sans URL connue (fermée, ou pas encore vue dans l'annuaire).
            if ($origine->url_actuelle === '') {
                continue;
            }

            try {
                // $adresses->map->ecriture() : raccourci de map(fn ($a) => $a->ecriture()).
                $textes = $this->pairs->lirePages($origine, $adresses->map->ecriture()->values()->all());
            } catch (ErreurApi) {
                // L'origine ne répond pas : ces adresses restent à convertir, on réessaiera dans une heure.
                continue;
            }

            foreach ($adresses as $ancienne) {
                $texte = $textes[$ancienne->ecriture()] ?? null;
                if ($texte === null) {
                    continue;
                }

                // Mode page : le texte complet de 3 200 caractères donne exactement une page chez nous.
                $nouvelle = Adresse::enregistrer($locale, Validation::valider($this->moteur->chercher($texte, 'page'))->adresse);
                $converties += $this->remplacer($ancienne, $nouvelle, $utilisateurId);
            }
        }

        foreach ($utilisateurId !== null ? [$utilisateurId] : self::membresConcernes($aConvertir) as $id) {
            // La date du dernier essai, montrée au membre par GET /app/moi/import.
            Cache::put(self::cleTentative($id), now()->toIso8601String(), now()->addDays(30));
        }

        return $converties;
    }

    /**
     * L'avancement pour un membre (EtatImport).
     *
     * @return array{a_convertir: int, derniere_tentative_le: string|null}
     */
    public static function etat(int $utilisateurId): array
    {
        return [
            'a_convertir' => MarquePage::query()->where('utilisateur_id', $utilisateurId)->where('a_convertir', true)->count()
                + Annotation::query()->where('utilisateur_id', $utilisateurId)->where('a_convertir', true)->count()
                + CollectionPage::query()->where('a_convertir', true)
                    ->whereIn('collection_id', fn ($q) => $q->select('id')->from('collections')->where('utilisateur_id', $utilisateurId))->count(),
            'derniere_tentative_le' => Cache::get(self::cleTentative($utilisateurId)),
        ];
    }

    /**
     * Fait pointer vers la nouvelle adresse tout ce qui visait l'ancienne en attente de conversion.
     * Deux marque-pages qui tombent sur la même page sont fusionnés (règle 20).
     */
    private function remplacer(Adresse $ancienne, Adresse $nouvelle, ?int $utilisateurId): int
    {
        return DB::transaction(function () use ($ancienne, $nouvelle, $utilisateurId) {
            $nombre = 0;

            $marquePages = MarquePage::query()->where('adresse_id', $ancienne->id)->where('a_convertir', true)
                ->when($utilisateurId !== null, fn ($q) => $q->where('utilisateur_id', $utilisateurId))->get();
            foreach ($marquePages as $marquePage) {
                $doublon = MarquePage::query()->where('utilisateur_id', $marquePage->utilisateur_id)->where('adresse_id', $nouvelle->id)->exists();
                // Le membre avait déjà un marque-page sur la page convertie : on fusionne (on supprime l'importé).
                $doublon ? $marquePage->delete() : $marquePage->update(['adresse_id' => $nouvelle->id, 'a_convertir' => false]);
                $nombre++;
            }

            $nombre += Annotation::query()->where('adresse_id', $ancienne->id)->where('a_convertir', true)
                ->when($utilisateurId !== null, fn ($q) => $q->where('utilisateur_id', $utilisateurId))
                ->update(['adresse_id' => $nouvelle->id, 'a_convertir' => false]);

            $nombre += CollectionPage::query()->where('adresse_id', $ancienne->id)->where('a_convertir', true)
                ->when($utilisateurId !== null, fn ($q) => $q->whereIn('collection_id', fn ($c) => $c->select('id')->from('collections')->where('utilisateur_id', $utilisateurId)))
                ->update(['adresse_id' => $nouvelle->id, 'a_convertir' => false]);

            return $nombre;
        });
    }

    /**
     * @return array<int, int>
     */
    private static function aConvertir(?int $utilisateurId): array
    {
        $parMembre = fn ($q) => $utilisateurId !== null ? $q->where('utilisateur_id', $utilisateurId) : $q;

        return collect()
            ->merge($parMembre(MarquePage::query()->where('a_convertir', true))->pluck('adresse_id'))
            ->merge($parMembre(Annotation::query()->where('a_convertir', true))->pluck('adresse_id'))
            ->merge(CollectionPage::query()->where('a_convertir', true)
                ->when($utilisateurId !== null, fn ($q) => $q->whereIn('collection_id', fn ($c) => $c->select('id')->from('collections')->where('utilisateur_id', $utilisateurId)))
                ->pluck('adresse_id'))
            ->map(fn ($id): int => (int) $id)->unique()->values()->all();
    }

    /**
     * @param  array<int, int>  $adresses
     * @return array<int, int>
     */
    private static function membresConcernes(array $adresses): array
    {
        return collect()
            ->merge(MarquePage::query()->whereIn('adresse_id', $adresses)->pluck('utilisateur_id'))
            ->merge(Annotation::query()->whereIn('adresse_id', $adresses)->pluck('utilisateur_id'))
            ->merge(DB::table('collections')->whereIn('id', CollectionPage::query()->whereIn('adresse_id', $adresses)->pluck('collection_id'))->pluck('utilisateur_id'))
            ->map(fn ($id): int => (int) $id)->unique()->values()->all();
    }

    private static function cleTentative(int $utilisateurId): string
    {
        return "import:{$utilisateurId}:derniere_tentative";
    }
}
