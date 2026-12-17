<?php

namespace App\Reseau;

use App\Bibliotheque\Validation;
use App\Contrat\SchemaDuContrat;
use App\Exceptions\ErreurApi;
use App\Models\Bibliotheque;
use Babel\Moteur\Moteur;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Appelle l'API publique d'un pair (une autre bibliothèque du réseau).
 *
 * - 2 secondes au plus par appel (contrat) ;
 * - chaque réponse est vérifiée contre le contrat avant d'être utilisée : hors contrat,
 *   c'est un échec (livrable 4, choix 7) ;
 * - un échec augmente le compteur du pair, qui passe hors ligne au 3e de suite ; un 429
 *   n'est pas un échec : le pair est occupé, son compteur ne bouge pas (choix 7 et 8).
 */
// Le seul endroit où notre serveur appelle un autre serveur Babel. Toutes les règles
// sont donc ici : délai de 2 secondes, réponse vérifiée contre le contrat,
// 3 échecs de suite -> pair hors ligne, 429 -> « occupé » (pas un échec).
// On ne fait JAMAIS confiance à la réponse d'un pair : tout est vérifié avant usage.
final class ClientPair
{
    // SchemaDuContrat vérifie une réponse JSON contre un schéma de docs/openapi.yaml.
    public function __construct(private readonly SchemaDuContrat $contrat) {}

    /**
     * Lit chez un pair ce que ses membres ont publié (B3, B4) et vérifie la réponse contre un
     * schéma du contrat. Rien n'est enregistré.
     *
     * @param  array<string, int>  $parametres
     * @return array<string, mixed>|null null si le pair répond 404 (collection inconnue ou privée)
     *
     * @throws ErreurApi 502 ERR_PEER_UNREACHABLE ou 503 ERR_PEER_BUSY
     */
    public function decouvrir(Bibliotheque $pair, string $chemin, string $schema, array $parametres = []): ?array
    {
        $reponse = $this->appeler($pair, $chemin.($parametres === [] ? '' : '?'.http_build_query($parametres)));

        // Une 404 propre (au format d'erreur du contrat) est une réponse normale : la collection
        // n'existe pas ou est privée. Le pair a bien répondu, ce n'est pas un échec.
        if ($reponse->status() === 404 && $this->contrat->verifier(json_decode($reponse->body(), false), 'ReponseErreur') === []) {
            $this->reussite($pair);

            return null;
        }

        // Décodé en objets (false) : le vérificateur de schéma distingue ainsi {} de [].
        $donnees = json_decode($reponse->body(), false);

        if (! $reponse->ok() || $this->contrat->verifier($donnees, $schema) !== []) {
            throw $this->echec($pair);
        }

        $this->reussite($pair);

        return $reponse->json();
    }

    /**
     * Lit une page chez un pair (B1). L'adresse doit déjà avoir été validée (F5).
     *
     * @throws ErreurApi 502 ERR_PEER_UNREACHABLE ou 503 ERR_PEER_BUSY
     */
    public function lirePage(Bibliotheque $pair, string $adresse): string
    {
        $reponse = $this->appeler($pair, '/pages/'.$adresse);
        $page = $reponse->json();

        // La réponse doit avoir exactement ces clés, dans cet ordre, nous renvoyer la page
        // demandée à la bonne bibliothèque, et un texte de 3 200 caractères de l'alphabet.
        $conforme = is_array($page)
            && array_keys($page) === ['bibliotheque', 'adresse', 'texte']
            && $page['bibliotheque'] === $pair->identifiant
            && $page['adresse'] === $adresse
            && self::estUnTexteDePage($page['texte']);

        if (! $reponse->ok() || ! $conforme) {
            throw $this->echec($pair);
        }

        $this->reussite($pair);

        return $page['texte'];
    }

    /**
     * Lit plusieurs pages chez un pair, par lots de 50 (POST /lectures) : l'appel compte pour
     * une seule requête dans son quota. Les adresses doivent déjà avoir été validées (F5).
     * Une adresse refusée par le pair est hors contrat : c'est un échec.
     *
     * @param  array<int, string>  $adresses
     * @return array<string, string> le texte de chaque page, par adresse
     *
     * @throws ErreurApi 502 ERR_PEER_UNREACHABLE ou 503 ERR_PEER_BUSY
     */
    public function lirePages(Bibliotheque $pair, array $adresses): array
    {
        $textes = [];

        // array_chunk découpe la liste en paquets de 50 (le maximum de POST /lectures).
        foreach (array_chunk($adresses, 50) as $lot) {
            $reponse = $this->appeler($pair, '/lectures', ['adresses' => $lot]);
            $resultat = $reponse->json();

            $conforme = is_array($resultat)
                && array_keys($resultat) === ['bibliotheque', 'elements']
                && $resultat['bibliotheque'] === $pair->identifiant
                && is_array($resultat['elements'])
                && count($resultat['elements']) === count($lot);

            foreach ($conforme ? $resultat['elements'] : [] as $i => $element) {
                $conforme = $conforme
                    && is_array($element)
                    && array_keys($element) === ['adresse', 'texte', 'erreurs']
                    && $element['adresse'] === $lot[$i]
                    && $element['erreurs'] === null
                    && self::estUnTexteDePage($element['texte']);

                if ($conforme) {
                    $textes[$lot[$i]] = $element['texte'];
                }
            }

            if (! $reponse->ok() || ! $conforme) {
                throw $this->echec($pair);
            }
        }

        $this->reussite($pair);

        return $textes;
    }

    /**
     * Cherche un texte déjà normalisé chez un pair (POST /recherches, B2). La réponse est
     * vérifiée contre le contrat : hors contrat, c'est un échec.
     *
     * @return array{adresse: string, texte_normalise: string}
     *
     * @throws ErreurApi 502 ERR_PEER_UNREACHABLE ou 503 ERR_PEER_BUSY
     */
    public function chercher(Bibliotheque $pair, string $texte, string $mode): array
    {
        $reponse = $this->appeler($pair, '/recherches', ['texte' => $texte, 'mode' => $mode]);
        $resultat = $reponse->json();

        $conforme = is_array($resultat)
            && array_keys($resultat) === ['bibliotheque', 'texte_normalise', 'mode', 'adresse']
            && $resultat['bibliotheque'] === $pair->identifiant
            && $resultat['mode'] === $mode
            && is_string($resultat['texte_normalise'])
            // Le texte normalisé : seulement les 29 caractères de l'alphabet (a-z, espace, virgule, point).
            && preg_match('/\A[a-z ,.]{1,3200}\z/', $resultat['texte_normalise']) === 1
            && is_string($resultat['adresse'])
            // L'adresse renvoyée doit être une adresse de PAGE valide selon nos propres règles.
            && Validation::valider($resultat['adresse'])->niveau() === 'page';

        if (! $reponse->ok() || ! $conforme) {
            throw $this->echec($pair);
        }

        $this->reussite($pair);

        return ['adresse' => $resultat['adresse'], 'texte_normalise' => $resultat['texte_normalise']];
    }

    /**
     * Relève les textes bannis d'un pair (GET /textes-bannis, B5) avec le jeton réseau.
     * Une entrée mal formée rend toute la réponse hors contrat.
     *
     * @return list<array{texte: string, motif: string|null}>
     *
     * @throws ErreurApi 502 ERR_PEER_UNREACHABLE ou 503 ERR_PEER_BUSY
     */
    public function textesBannis(Bibliotheque $pair, string $jeton): array
    {
        $reponse = $this->appeler($pair, '/textes-bannis', null, $jeton);
        $elements = $reponse->json('elements');
        $conforme = $reponse->ok() && array_keys((array) $reponse->json()) === ['elements'] && is_array($elements) && array_is_list($elements);
        $textes = [];

        foreach ($conforme ? $elements : [] as $element) {
            $conforme = $conforme
                && is_array($element)
                && is_string($element['texte'] ?? null)
                && preg_match('/\A[a-z,.]+( [a-z,.]+)*\z/', $element['texte']) === 1
                && strlen($element['texte']) <= Moteur::LONGUEUR_PAGE
                && (! isset($element['motif']) || is_string($element['motif']));

            if ($conforme) {
                $textes[] = ['texte' => $element['texte'], 'motif' => $element['motif'] ?? null];
            }
        }

        if (! $conforme) {
            throw $this->echec($pair);
        }

        $this->reussite($pair);

        return $textes;
    }

    private static function estUnTexteDePage(mixed $texte): bool
    {
        return is_string($texte)
            // strlen compte les octets : l'alphabet étant en ASCII, octets = caractères (3 200).
            && strlen($texte) === Moteur::LONGUEUR_PAGE
            && preg_match('/\A[a-z ,.]+\z/', $texte) === 1;
    }

    /**
     * @param  array<string, mixed>|null  $corps  null pour un GET, sinon le corps JSON d'un POST
     * @param  string|null  $jeton  le jeton réseau, pour la seule route GET /textes-bannis
     */
    private function appeler(Bibliotheque $pair, string $chemin, ?array $corps = null, ?string $jeton = null): Response
    {
        // L'URL actuelle du pair vient de l'annuaire ; rtrim évite un double « / ».
        $url = rtrim($pair->url_actuelle, '/').'/api/v1'.$chemin;

        try {
            // Le client HTTP de Laravel (Guzzle). timeout : 2 s pour toute la réponse ;
            // connectTimeout : 2 s pour établir la connexion. when() n'ajoute le jeton réseau
            // (Authorization: Bearer) que pour /textes-bannis.
            $client = Http::acceptJson()
                ->timeout(config('bibliotheque.delai_pair_ms') / 1000)
                ->connectTimeout(config('bibliotheque.delai_pair_ms') / 1000)
                ->when($jeton !== null, fn ($client) => $client->withToken($jeton));
            $reponse = $corps === null ? $client->get($url) : $client->post($url, $corps);
        } catch (ConnectionException) {
            // Pair éteint, nom de domaine inconnu, délai dépassé : un échec.
            throw $this->echec($pair);
        }

        // 429 : le pair nous limite. Il est vivant, donc ce n'est PAS un échec : on ne le
        // compte pas, et le résultat sera « occupe » (503 ERR_PEER_BUSY).
        if ($reponse->status() === 429) {
            $attente = (int) $reponse->header('Retry-After');

            throw ErreurApi::une(
                'ERR_PEER_BUSY',
                'bibliotheque',
                'La bibliothèque voisine est occupée, réessayez plus tard.',
                503,
                $attente >= 1 ? ['Retry-After' => $attente] : [],
            );
        }

        return $reponse;
    }

    private function echec(Bibliotheque $pair): ErreurApi
    {
        // Un échec de plus. Au 3e de suite (config echecs_avant_hors_ligne), le pair passe hors
        // ligne : on ne l'interrogera plus pendant les recherches tant qu'il ne s'annonce pas.
        $echecs = $pair->echecs_consecutifs + 1;

        $pair->forceFill([
            'echecs_consecutifs' => $echecs,
            'etat' => $echecs >= config('bibliotheque.echecs_avant_hors_ligne') ? 'hors_ligne' : $pair->etat,
        ])->save();

        return ErreurApi::une('ERR_PEER_UNREACHABLE', 'bibliotheque', 'La bibliothèque voisine ne répond pas.', 502);
    }

    private function reussite(Bibliotheque $pair): void
    {
        $pair->forceFill([
            // Une seule réussite remet le compteur à zéro et le pair en ligne.
            'echecs_consecutifs' => 0,
            'etat' => 'en_ligne',
            'dernier_contact_le' => now(),
        ])->save();
    }
}
