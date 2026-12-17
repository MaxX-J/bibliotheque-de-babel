<?php

namespace App\Reseau;

use App\Models\Bibliotheque;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * L'annuaire du réseau (documentation-annuaire.md) : on s'y annonce avec notre URL publique,
 * il nous renvoie les autres bibliothèques. Aucune page ni recherche ne passe par lui.
 *
 * L'identifiant d'une bibliothèque est stable, son URL change (ngrok) : on retrouve chaque
 * pair par son identifiant et on met à jour son URL (règle 6).
 */
// Le dialogue avec l'annuaire central du réseau : on s'y annonce (notre URL) et il nous
// donne la liste des pairs. Appelé toutes les 5 minutes par la commande
// bibliotheque:annoncer (routes/console.php).
final class Annuaire
{
    /**
     * POST /api/v1/annonce : annonce notre URL publique et met à jour la liste des pairs.
     *
     * @return array{pairs: int, en_ligne: int, avertissements: list<string>, annonce_suivante_s: int|null}
     *
     * @throws RuntimeException si l'annuaire refuse ou ne répond pas
     */
    public function annoncer(): array
    {
        // Notre URL publique (APP_URL dans .env, par exemple une URL ngrok en développement).
        $url = rtrim((string) config('app.url'), '/');
        $reponse = $this->appeler(fn (PendingRequest $client) => $client->post($this->url('/annonce'), ['url' => $url]));
        $corps = $reponse->json();

        $locale = Bibliotheque::locale();
        $locale->forceFill(['url_actuelle' => $url, 'vue_annuaire_le' => now()])->save();

        $bilan = $this->enregistrerPairs($corps['pairs'] ?? []);

        return $bilan + [
            'avertissements' => array_values(array_filter((array) ($corps['avertissements'] ?? []), 'is_string')),
            'annonce_suivante_s' => is_int($corps['annonce_suivante_s'] ?? null) ? $corps['annonce_suivante_s'] : null,
        ];
    }

    /**
     * GET /api/v1/pairs : relit la liste des pairs sans s'annoncer.
     *
     * @return array{pairs: int, en_ligne: int}
     *
     * @throws RuntimeException
     */
    public function relirePairs(): array
    {
        $reponse = $this->appeler(fn (PendingRequest $client) => $client->get($this->url('/pairs')));

        return $this->enregistrerPairs($reponse->json('pairs') ?? []);
    }

    /**
     * Range les pairs dans la table des bibliothèques. Les données viennent de l'extérieur :
     * une entrée mal formée est ignorée. Si l'empreinte de clé d'un pair change, on le date :
     * les adresses enregistrées vers lui ne désignent plus les mêmes textes (A9).
     *
     * @param  mixed  $pairs
     * @return array{pairs: int, en_ligne: int}
     */
    private function enregistrerPairs($pairs): array
    {
        $locale = Bibliotheque::locale();
        $compte = ['pairs' => 0, 'en_ligne' => 0];

        foreach (is_array($pairs) ? $pairs : [] as $pair) {
            if (! self::estUnPair($pair) || $pair['identifiant'] === $locale->identifiant) {
                continue;
            }

            // firstOrNew : la bibliothèque existante, ou un nouveau modèle PAS encore enregistré
            // (le save() plus bas fera l'INSERT ou l'UPDATE).
            $bibliotheque = Bibliotheque::query()->firstOrNew(['identifiant' => $pair['identifiant']]);
            $empreinte = is_string($pair['empreinte_cle'] ?? null) ? $pair['empreinte_cle'] : null;
            $enLigne = ($pair['en_ligne'] ?? false) === true;

            // La clé du pair a changé : ses pages ne sont plus les mêmes. On note la date pour
            // prévenir l'administrateur (A9).
            if ($bibliotheque->exists && $empreinte !== null && $bibliotheque->empreinte_cle !== null && $bibliotheque->empreinte_cle !== $empreinte) {
                $bibliotheque->cle_changee_le = now();
            }

            $bibliotheque->fill([
                'nom' => is_string($pair['nom'] ?? null) && $pair['nom'] !== '' ? $pair['nom'] : $pair['identifiant'],
                'url_actuelle' => rtrim($pair['url'], '/'),
                'est_locale' => false,
                'empreinte_cle' => $empreinte ?? $bibliotheque->empreinte_cle,
                'vue_annuaire_le' => self::date($pair['derniere_annonce_le'] ?? null) ?? now(),
            ]);

            // Hors ligne pour l'annuaire : on ne l'interroge plus. En ligne pour l'annuaire :
            // on le reprend, sauf s'il a échoué 3 fois de suite chez nous (livrable 4, choix 8).
            $bibliotheque->etat = ! $enLigne
                ? 'hors_ligne'
                : ($bibliotheque->echecs_consecutifs >= config('bibliotheque.echecs_avant_hors_ligne') ? 'hors_ligne' : 'en_ligne');

            $bibliotheque->save();
            $compte['pairs']++;
            $compte['en_ligne'] += $bibliotheque->etat === 'en_ligne' ? 1 : 0;
        }

        return $compte;
    }

    // Les données de l'annuaire viennent de l'extérieur : identifiant au bon format et URL
    // en http(s) seulement (pas de file:// ou javascript:).
    private static function estUnPair(mixed $pair): bool
    {
        return is_array($pair)
            && is_string($pair['identifiant'] ?? null)
            && preg_match('/\A[a-z0-9][a-z0-9-]{1,31}\z/', $pair['identifiant']) === 1
            && is_string($pair['url'] ?? null)
            && filter_var($pair['url'], FILTER_VALIDATE_URL) !== false
            && in_array(parse_url($pair['url'], PHP_URL_SCHEME), ['http', 'https'], true);
    }

    private static function date(mixed $valeur): ?Carbon
    {
        try {
            return is_string($valeur) ? Carbon::parse($valeur) : null;
        } catch (\Throwable) {
            return null;
        }
    }

    private function url(string $chemin): string
    {
        return config('bibliotheque.annuaire.url').'/api/v1'.$chemin;
    }

    /**
     * @param  callable(PendingRequest): Response  $requete
     */
    private function appeler(callable $requete): Response
    {
        $secret = config('bibliotheque.annuaire.secret');

        if (! is_string($secret) || $secret === '') {
            throw new RuntimeException('BABEL_SECRET_ANNONCE est vide dans .env : créez votre bibliothèque sur l\'annuaire et copiez son secret d\'annonce.');
        }

        try {
            // withToken : notre secret d'annonce dans Authorization: Bearer (BABEL_SECRET_ANNONCE).
            $reponse = $requete(Http::acceptJson()->withToken($secret)->timeout(config('bibliotheque.annuaire.delai_s')));
        } catch (ConnectionException $e) {
            throw new RuntimeException('L\'annuaire ne répond pas : '.$e->getMessage());
        }

        if (! $reponse->successful()) {
            $erreur = $reponse->json('erreurs.0');
            $detail = is_array($erreur) ? ($erreur['code'] ?? '?').' : '.($erreur['message'] ?? '') : 'réponse inattendue';

            throw new RuntimeException("L'annuaire a refusé ({$reponse->status()}) : {$detail}");
        }

        return $reponse;
    }
}
