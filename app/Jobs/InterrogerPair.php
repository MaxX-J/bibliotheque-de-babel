<?php

namespace App\Jobs;

use App\Exceptions\ErreurApi;
use App\Models\Bibliotheque;
use App\Reseau\ClientPair;
use App\Reseau\RechercheReseau;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Une tâche par pair pendant une recherche réseau (livrable 4, étapes 8 à 10) : interroge le
 * pair (2 secondes au plus), vérifie sa réponse contre le contrat et publie le résultat.
 *
 * Le moteur n'est pas dans la charge de la tâche (il refuse d'être sérialisé) : seuls des
 * identifiants et le texte cherché y voyagent.
 */
class InterrogerPair implements ShouldQueue
{
    use Queueable;

    /** Une seule tentative : un pair qui ne répond pas est « sans réponse », on ne réessaie pas. */
    public int $tries = 1;

    public function __construct(
        public string $identifiant,
        public int $pairId,
        public string $texte,
        public string $mode,
    ) {}

    public function handle(ClientPair $pairs, RechercheReseau $recherche): void
    {
        $pair = Bibliotheque::query()->find($this->pairId);

        if ($pair === null) {
            return;
        }

        try {
            $trouve = $pairs->chercher($pair, $this->texte, $this->mode);
            $resultat = ['statut' => 'trouve', 'adresse' => $trouve['adresse'], 'texte_normalise' => $trouve['texte_normalise']];
        } catch (ErreurApi $e) {
            $occupe = ($e->erreurs[0]['code'] ?? null) === 'ERR_PEER_BUSY';
            $resultat = ['statut' => $occupe ? 'occupe' : 'sans_reponse', 'adresse' => null, 'texte_normalise' => null];
        }

        $recherche->enregistrer($this->identifiant, ['bibliotheque' => $pair->identifiant] + $resultat);
    }
}
