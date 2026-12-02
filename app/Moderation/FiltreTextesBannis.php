<?php

namespace App\Moderation;

use App\Bibliotheque\Validation;
use App\Exceptions\ErreurApi;
use App\Models\Bibliotheque;
use App\Models\TexteBanni;
use App\Reseau\ClientPair;
use Babel\Moteur\Moteur;
use Illuminate\Support\Str;

/**
 * Avant de montrer une collection ou des pages populaires d'une autre bibliothèque (V21), on
 * lit les pages désignées et on retire celles qui contiennent un de nos textes bannis
 * appliqués (livrable 3, étape 6). Rien n'est enregistré.
 *
 * Une page qu'on ne peut pas lire (bibliothèque inconnue ou qui ne répond pas) n'est pas
 * vérifiée : elle reste montrée, comme toute page tant qu'on n'y a pas trouvé de texte banni.
 */
final class FiltreTextesBannis
{
    public function __construct(
        private readonly Moteur $moteur,
        private readonly ClientPair $pairs,
    ) {}

    /**
     * @param  list<array<string, mixed>>  $pages  chacune avec « bibliotheque » et « adresse »
     * @return list<array<string, mixed>> les pages gardées, dans le même ordre
     */
    public function filtrer(array $pages): array
    {
        $textes = TexteBanni::query()->where('statut', 'applique')->pluck('texte')->all();

        if ($textes === [] || $pages === []) {
            return $pages;
        }

        $lues = [];
        foreach (collect($pages)->groupBy('bibliotheque') as $identifiant => $groupe) {
            $adresses = $groupe->pluck('adresse')->unique()->filter(fn (string $a) => Validation::valider($a)->niveau() === 'page')->map(fn (string $a): string => $a)->values()->all();
            $lues[$identifiant] = $this->lire((string) $identifiant, $adresses);
        }

        return array_values(array_filter($pages, function (array $page) use ($lues, $textes) {
            $texte = $lues[$page['bibliotheque']][$page['adresse']] ?? null;

            return $texte === null || ! Str::contains($texte, $textes);
        }));
    }

    /**
     * @param  array<int, string>  $adresses
     * @return array<string, string>
     */
    private function lire(string $identifiant, array $adresses): array
    {
        $bibliotheque = Bibliotheque::query()->where('identifiant', $identifiant)->first();

        if ($bibliotheque === null || $adresses === []) {
            return [];
        }

        if ($bibliotheque->est_locale) {
            return array_combine($adresses, array_map(fn (string $a) => $this->moteur->lire($a), $adresses));
        }

        try {
            return $bibliotheque->url_actuelle === '' ? [] : $this->pairs->lirePages($bibliotheque, $adresses);
        } catch (ErreurApi) {
            return [];
        }
    }
}
