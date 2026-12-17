<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Événement « terminee » du canal recherche-reseau.{identifiant} : toutes les tâches sont
 * finies (schéma EvenementTerminee), pour le bilan « 7 pairs sur 9 ont répondu ».
 */
// ShouldBroadcastNow : diffusé tout de suite, dans le processus qui le déclenche (ici le
// worker). ShouldBroadcast (sans Now) passerait par une tâche de plus dans la file.
class RechercheReseauTerminee implements ShouldBroadcastNow
{
    use Dispatchable;

    /**
     * @param  list<string>  $absents  pairs sans réponse, occupés ou hors ligne
     */
    public function __construct(
        public string $identifiant,
        public int $interroges,
        public int $ontRepondu,
        public array $absents,
    ) {}

    // Le canal où publier : PUBLIC (Channel, pas PrivateChannel), aucune authentification.
    // C'est sans risque : l'identifiant est un UUID v4 tiré au hasard, impossible à deviner.
    public function broadcastOn(): Channel
    {
        return new Channel("recherche-reseau.{$this->identifiant}");
    }

    // Le nom de l'événement reçu par le front. Avec Laravel Echo, on l'écoute avec un
    // point devant (.listen('.terminee')) car ce n'est pas le nom de la classe PHP.
    public function broadcastAs(): string
    {
        return 'terminee';
    }

    /**
     * @return array{identifiant: string, interroges: int, ont_repondu: int, absents: list<string>}
     */
    // Le contenu exact du message envoyé (sinon Laravel enverrait toutes les propriétés
    // publiques avec leurs noms PHP en camelCase).
    // Ici : ont_repondu en snake_case, comme le schéma EvenementTerminee du contrat.
    public function broadcastWith(): array
    {
        return [
            'identifiant' => $this->identifiant,
            'interroges' => $this->interroges,
            'ont_repondu' => $this->ontRepondu,
            'absents' => $this->absents,
        ];
    }
}
