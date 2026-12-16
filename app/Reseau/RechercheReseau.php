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
    // Une recherche vit 15 minutes dans le cache, puis disparaît toute seule (pas de table,
    // pas de nettoyage). Le cache est stocké en base (CACHE_STORE=database), partagé
    // entre le serveur web et le worker de la file d'attente.
    private const DUREE_S = 15 * 60;

    /**
     * @param  array{texte_normalise: string, mode: string, adresse: string}  $locale  le résultat chez nous
     * @return array<string, mixed> le corps de la réponse 202 (RechercheReseauLancee)
     *
     * @throws ErreurApi 409 si l'identifiant a déjà servi
     */
    public function lancer(string $identifiant, array $locale): array
    {
        // Tous les pairs connus, puis séparés en deux : ceux qu'on interroge (en ligne) et les
        // absents (hors ligne ou inconnus), annoncés tout de suite au front.
        $pairs = Bibliotheque::query()->where('est_locale', false)->orderBy('identifiant')->get();
        // Ici where() filtre une Collection PHP déjà chargée, pas une requête SQL.
        // values() renumérote les clés à partir de 0.
        $interroges = $pairs->where('etat', 'en_ligne')->values();
        $absents = $pairs->where('etat', '!=', 'en_ligne')->pluck('identifiant')->values()->all();

        // L'état complet de la recherche, gardé en cache sous la clé recherche-reseau:{identifiant}.
        $etat = [
            'identifiant' => $identifiant,
            'texte_normalise' => $locale['texte_normalise'],
            'mode' => $locale['mode'],
            'locale' => ['bibliotheque' => Bibliotheque::locale()->identifiant, 'adresse' => $locale['adresse']],
            'interroges' => $interroges->pluck('identifiant')->all(),
            'absents' => $absents,
            'lancee_le' => now()->toIso8601String(),
        ];

        // Cache::add n'écrit que si la clé n'existe pas encore, et renvoie false sinon : c'est
        // atomique, donc deux lancements avec le même identifiant ne peuvent pas passer tous
        // les deux. Le second reçoit 409.
        if (! Cache::add(self::cle($identifiant), $etat, self::DUREE_S)) {
            throw ErreurApi::doublon('identifiant', 'Une recherche porte déjà cet identifiant : tirez-en un nouveau.');
        }

        // Le compteur des réponses existe dès le départ : avec le cache en base (production),
        // increment() sur une clé absente renvoie false au lieu de 1.
        Cache::put(self::cle($identifiant).':arrivees', 0, self::DUREE_S);

        foreach ($interroges as $pair) {
            // dispatch() dépose une tâche dans la file d'attente (table jobs) et rend la main tout
            // de suite : la réponse 202 part sans attendre les pairs. Le worker (queue:work)
            // exécute les tâches en arrière-plan.
            InterrogerPair::dispatch($identifiant, $pair->id, $locale['texte_normalise'], $locale['mode']);
        }

        // Aucun pair en ligne : aucune tâche ne terminera la recherche, on la termine ici.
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
            // Le nom du canal WebSocket où écouter les résultats.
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
        // Appelée par le job InterrogerPair, dans le worker, quand un pair a répondu ou échoué.
        // Recherche expirée (plus de 15 minutes) : on ignore le résultat.
        $etat = Cache::get(self::cle($identifiant));

        if ($etat === null) {
            return;
        }

        // increment est atomique : si deux workers finissent en même temps, chacun reçoit un
        // numéro différent (1, 2, 3…). Ce numéro range le résultat et compte les arrivées.
        $arrivee = Cache::increment(self::cle($identifiant).':arrivees');
        // += sur un tableau : ajoute la clé recu_le.
        $resultat += ['recu_le' => now()->toIso8601String()];
        // Chaque résultat a sa propre clé (…:resultat:1, …:resultat:2) : pas de tableau partagé
        // à relire et réécrire, donc pas de résultat perdu entre deux workers.
        Cache::put(self::cle($identifiant).":resultat:{$arrivee}", $resultat, self::DUREE_S);

        // Publié tout de suite sur le WebSocket : le front affiche ce pair sans attendre les autres.
        self::publier(new ResultatRechercheReseau($identifiant, $resultat));

        // Le dernier pair attendu vient d'arriver : la recherche est terminée.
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
            // Le même état que ce que le WebSocket a envoyé : le secours GET donne la même chose.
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
        // Cache::add encore : même si terminer() est appelé deux fois, l'événement « terminee »
        // n'est publié qu'une seule fois.
        if (! Cache::add(self::cle($identifiant).':terminee', true, self::DUREE_S)) {
            return;
        }

        $resultats = $this->resultats($identifiant);
        // Le bilan : les pairs qui n'ont pas trouvé (sans réponse, occupés) + les absents.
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
            // event() déclenche l'événement ; comme il implémente ShouldBroadcastNow, Laravel
            // l'envoie aussitôt à Reverb, qui le pousse à tous les abonnés du canal.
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
