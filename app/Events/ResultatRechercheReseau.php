<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Événement « resultat » du canal public recherche-reseau.{identifiant} : un pair a répondu,
 * ou a échoué (schéma EvenementResultat). L'identifiant, tiré au hasard, est impossible à deviner.
 */
// ShouldBroadcastNow : envoyé à Reverb tout de suite, sans repasser par la file d'attente.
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

    // Le canal où publier : PUBLIC (Channel, pas PrivateChannel), aucune authentification.
    // C'est sans risque : l'identifiant est un UUID v4 tiré au hasard, impossible à deviner.
    public function broadcastOn(): Channel
    {
        return new Channel("recherche-reseau.{$this->identifiant}");
    }

    // Le nom de l'événement reçu par le front. Avec Laravel Echo, on l'écoute avec un
    // point devant (.listen('.resultat')) car ce n'est pas le nom de la classe PHP.
    public function broadcastAs(): string
    {
        return 'resultat';
    }

    /**
     * @return array{identifiant: string, resultat: array<string, mixed>}
     */
    // Le contenu exact du message envoyé (sinon Laravel enverrait toutes les propriétés
    // publiques avec leurs noms PHP en camelCase).
    public function broadcastWith(): array
    {
        return ['identifiant' => $this->identifiant, 'resultat' => $this->resultat];
    }
}
