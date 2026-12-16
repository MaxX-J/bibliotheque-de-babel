<?php

namespace App\Jobs;

use App\Migration\ConversionAdresses;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * La conversion des adresses importées, en tâche de fond (livrable 4, migration, étape 4) :
 * juste après un import pour ce membre, puis chaque heure pour tous (routes/console.php).
 */
class ConvertirAdressesImportees implements ShouldQueue
{
    use Queueable;

    // Avec un id : seulement les adresses de ce membre (juste après son import).
    // Sans id (null) : tous les membres (passage de chaque heure).
    public function __construct(public ?int $utilisateurId = null) {}

    public function handle(ConversionAdresses $conversion): void
    {
        $conversion->convertir($this->utilisateurId);
    }
}
