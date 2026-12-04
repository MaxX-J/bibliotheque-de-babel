<?php

namespace App\Reseau;

use App\Events\RechercheReseauTerminee;
use App\Events\ResultatRechercheReseau;
use App\Exceptions\ErreurApi;
use App\Jobs\InterrogerPair;
use App\Models\Bibliotheque;
use Illuminate\Broadcasting\BroadcastException;
use Illuminate\Support\Facades\Cache;

/**
 * La recherche sur tout le réseau (V15, livrable 4, « La recherche sur le réseau, pas à pas »).
 *
 * On cherche chez nous, on dépose une tâche par pair en ligne et on répond tout de suite.
 * Chaque tâche publie son résultat dès qu'il arrive ; la dernière publie « terminee ».
 * L'état reste lisible en cache (pas en base) au moins 10 minutes. Il ne contient que des
 * adresses et le texte cherché, jamais de texte de page.
 */
final class RechercheReseau
{
    private const DUREE_S = 15 * 60;

    /**
     * @param  array{texte_normalise: string, mode: string, adresse: string}  $locale  le résultat chez nous
     * @return array<string, mixed> le corps de la réponse 202 (RechercheReseauLancee)
     *
     * @throws ErreurApi 409 si l'identifiant a déjà servi
     */
    public function lancer(string $identifiant, array $locale): array
    {
        $pairs = Bibliotheque::query()->where('est_locale', false)->orderBy('identifiant')->get();
        $interroges = $pairs->where('etat', 'en_ligne')->values();
        $absents = $pairs->where('etat', '!=', 'en_ligne')->pluck('identifiant')->values()->all();

        $etat = [
            'identifiant' => $identifiant,
            'texte_normalise' => $locale['texte_normalise'],
            'mode' => $locale['mode'],
            'locale' => ['bibliotheque' => Bibliotheque::locale()->identifiant, 'adresse' => $locale['adresse']],
            'interroges' => $interroges->pluck('identifiant')->all(),
            'absents' => $absents,
            'lancee_le' => now()->toIso8601String(),
        ];

        if (! Cache::add(self::cle($identifiant), $etat, self::DUREE_S)) {
            throw ErreurApi::doublon('identifiant', 'Une recherche porte déjà cet identifiant : tirez-en un nouveau.');
        }

        foreach ($interroges as $pair) {
            InterrogerPair::dispatch($identifiant, $pair->id, $locale['texte_normalise'], $locale['mode']);
        }

        if ($interroges->isEmpty()) {
            $this->terminer($identifiant, $etat);
        }

        return [
            'identifiant' => $identifiant,
            'texte_normalise' => $etat['texte_normalise'],
            'mode' => $etat['mode'],
            'locale' => $etat['locale'],
            'interroges' => $etat['interroges'],
            'absents' => $absents,
            'delai_pair_ms' => config('bibliotheque.delai_pair_ms'),
            'canal' => "recherche-reseau.{$identifiant}",
        ];
    }

    /**
     * Le résultat d'un pair : trouve, sans_reponse ou occupe. Publié tout de suite.
     *
     * @param  array{bibliotheque: string, statut: string, adresse: string|null, texte_normalise: string|null}  $resultat
     */
    public function enregistrer(string $identifiant, array $resultat): void
    {
        $etat = Cache::get(self::cle($identifiant));

        if ($etat === null) {
            return;
        }

        $arrivee = Cache::increment(self::cle($identifiant).':arrivees');
        $resultat += ['recu_le' => now()->toIso8601String()];
        Cache::put(self::cle($identifiant).":resultat:{$arrivee}", $resultat, self::DUREE_S);

        self::publier(new ResultatRechercheReseau($identifiant, $resultat));

        if ($arrivee >= count($etat['interroges'])) {
            $this->terminer($identifiant, $etat);
        }
    }

    /**
     * L'état de la recherche (EtatRechercheReseau), ou null si elle est inconnue ou trop ancienne.
     *
     * @return array<string, mixed>|null
     */
    public function etat(string $identifiant): ?array
    {
        $etat = Cache::get(self::cle($identifiant));

        if ($etat === null) {
            return null;
        }

        return [
            'identifiant' => $etat['identifiant'],
            'texte_normalise' => $etat['texte_normalise'],
            'mode' => $etat['mode'],
            'etat' => Cache::has(self::cle($identifiant).':terminee') ? 'terminee' : 'en_cours',
            'locale' => $etat['locale'],
            'interroges' => $etat['interroges'],
            'absents' => $etat['absents'],
            'resultats' => $this->resultats($identifiant),
            'lancee_le' => $etat['lancee_le'],
        ];
    }

    /**
     * Les résultats déjà arrivés, dans l'ordre d'arrivée.
     *
     * @return list<array<string, mixed>>
     */
    private function resultats(string $identifiant): array
    {
        $nombre = (int) Cache::get(self::cle($identifiant).':arrivees', 0);
        $resultats = [];

        for ($i = 1; $i <= $nombre; $i++) {
            $resultat = Cache::get(self::cle($identifiant).":resultat:{$i}");
            if ($resultat !== null) {
                $resultats[] = $resultat;
            }
        }

        return $resultats;
    }

    /**
     * @param  array<string, mixed>  $etat
     */
    private function terminer(string $identifiant, array $etat): void
    {
        if (! Cache::add(self::cle($identifiant).':terminee', true, self::DUREE_S)) {
            return;
        }

        $resultats = $this->resultats($identifiant);
        $sansReponse = array_column(array_filter($resultats, fn (array $r) => $r['statut'] !== 'trouve'), 'bibliotheque');

        self::publier(new RechercheReseauTerminee(
            $identifiant,
            count($etat['interroges']),
            count(array_filter($resultats, fn (array $r) => $r['statut'] === 'trouve')),
            array_values(array_merge($sansReponse, $etat['absents'])),
        ));
    }

    /**
     * Publie un événement sur le canal temps réel. Si Reverb ne répond pas, on le signale
     * dans les journaux sans faire échouer la tâche : l'état reste en cache et
     * GET /app/recherches-reseau/{identifiant} le donne quand même, « terminee » compris.
     */
    private static function publier(object $evenement): void
    {
        try {
            event($evenement);
        } catch (BroadcastException $e) {
            report($e);
        }
    }

    private static function cle(string $identifiant): string
    {
        return "recherche-reseau:{$identifiant}";
    }
}
