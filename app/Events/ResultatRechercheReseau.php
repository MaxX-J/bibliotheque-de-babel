<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Événement « resultat » du canal public recherche-reseau.{identifiant} : un pair a répondu,
 * ou a échoué (schéma EvenementResultat). L'identifiant, tiré au hasard, est impossible à deviner.
 */
class ResultatRechercheReseau implements ShouldBroadcastNow
{
    use Dispatchable;

    /**
     * @param  array<string, mixed>  $resultat
     */
    public function __construct(
        public string $identifiant,
        public array $resultat,
    ) {}

    public function broadcastOn(): Channel
    {
        return new Channel("recherche-reseau.{$this->identifiant}");
    }

    public function broadcastAs(): string
    {
        return 'resultat';
    }

    /**
     * @return array{identifiant: string, resultat: array<string, mixed>}
     */
    public function broadcastWith(): array
    {
        return ['identifiant' => $this->identifiant, 'resultat' => $this->resultat];
    }
}
