<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Événement « terminee » du canal recherche-reseau.{identifiant} : toutes les tâches sont
 * finies (schéma EvenementTerminee), pour le bilan « 7 pairs sur 9 ont répondu ».
 */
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

    public function broadcastOn(): Channel
    {
        return new Channel("recherche-reseau.{$this->identifiant}");
    }

    public function broadcastAs(): string
    {
        return 'terminee';
    }

    /**
     * @return array{identifiant: string, interroges: int, ont_repondu: int, absents: list<string>}
     */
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
