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
// ShouldQueue : InterrogerPair::dispatch(...) ne l'exécute pas tout de suite, il le
// range dans la file (table jobs). Le worker « php artisan queue:work » le reprend
// et appelle handle(). Une tâche par pair : les pairs sont interrogés séparément,
// et un pair lent ne bloque pas la réponse 202.
class InterrogerPair implements ShouldQueue
{
    // Queueable : dispatch(), choix de la file, délai…
    use Queueable;

    /** Une seule tentative : un pair qui ne répond pas est « sans réponse », on ne réessaie pas. */
    public int $tries = 1;

    // Ces propriétés publiques sont sérialisées dans la table jobs, puis recréées par le worker.
    // On n'y met que des valeurs simples (ids, textes), pas des objets lourds.
    public function __construct(
        public string $identifiant,
        public int $pairId,
        public string $texte,
        public string $mode,
    ) {}

    // handle() reçoit ses dépendances par injection, comme un contrôleur.
    public function handle(ClientPair $pairs, RechercheReseau $recherche): void
    {
        // On relit le pair en base : il a pu être supprimé entre le dépôt et l'exécution.
        $pair = Bibliotheque::query()->find($this->pairId);

        if ($pair === null) {
            return;
        }

        try {
            // POST /api/v1/recherches chez le pair, 2 secondes au plus, réponse vérifiée contre le contrat.
            $trouve = $pairs->chercher($pair, $this->texte, $this->mode);
            $resultat = ['statut' => 'trouve', 'adresse' => $trouve['adresse'], 'texte_normalise' => $trouve['texte_normalise']];
        } catch (ErreurApi $e) {
            // Toute panne du pair (délai dépassé, 5xx, réponse hors contrat) devient « sans_reponse » ;
            // une 429 (le pair nous limite) devient « occupe ». La tâche ne plante jamais.
            $occupe = ($e->erreurs[0]['code'] ?? null) === 'ERR_PEER_BUSY';
            $resultat = ['statut' => $occupe ? 'occupe' : 'sans_reponse', 'adresse' => null, 'texte_normalise' => null];
        }

        // Range le résultat en cache et le publie sur le WebSocket.
        $recherche->enregistrer($this->identifiant, ['bibliotheque' => $pair->identifiant] + $resultat);
    }
}
