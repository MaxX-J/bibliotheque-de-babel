<?php

namespace App\Console\Commands;

use App\Reseau\Annuaire;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use RuntimeException;

/**
 * S'annonce à l'annuaire (POST /api/v1/annonce) et met à jour la liste des pairs.
 * À lancer au démarrage ; le planificateur la relance toutes les 5 minutes (routes/console.php).
 */
// Signature : le nom de la commande (php artisan bibliotheque:annoncer) et ses options.
// Laravel découvre seul les commandes de app/Console/Commands.
#[Signature('bibliotheque:annoncer {--pairs : Relire seulement la liste des pairs (GET /api/v1/pairs), sans s\'annoncer}')]
#[Description('Annonce notre URL publique à l\'annuaire et met à jour les bibliothèques du réseau')]
class AnnoncerBibliotheque extends Command
{
    // handle() est exécutée au lancement ; ses paramètres sont injectés comme dans un contrôleur.
    // Elle renvoie un code de sortie : SUCCESS (0) ou FAILURE (1), utile pour le planificateur.
    public function handle(Annuaire $annuaire): int
    {
        try {
            // $this->option('pairs') : vrai si on a lancé la commande avec --pairs.
            $bilan = $this->option('pairs') ? $annuaire->relirePairs() : $annuaire->annoncer();
        } catch (RuntimeException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        if (! $this->option('pairs')) {
            $this->components->info('Annonce acceptée pour '.config('app.url'));
        }

        // $this->components : l'affichage mis en forme d'Artisan (info, error, warn…).
        $this->components->twoColumnDetail('Pairs connus', (string) $bilan['pairs']);
        $this->components->twoColumnDetail('Pairs en ligne', (string) $bilan['en_ligne']);

        foreach ($bilan['avertissements'] ?? [] as $avertissement) {
            $this->components->warn('Identité hors contrat : '.$avertissement);
        }

        return self::SUCCESS;
    }
}
