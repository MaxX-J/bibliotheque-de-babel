<?php

namespace App\Console\Commands;

use App\Exceptions\ErreurApi;
use App\Models\Bibliotheque;
use App\Models\TexteBanni;
use App\Reseau\ClientPair;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Relève les textes bannis des pairs en ligne avec le jeton réseau (B5, livrable 4,
 * modération en réseau, étape 3). Un texte nouveau est enregistré « propose » : c'est
 * l'administrateur qui l'applique ou le rejette (A7). Rien n'est appliqué tout seul.
 */
#[Signature('bibliotheque:relever-textes-bannis')]
#[Description('Relève les textes bannis des pairs en ligne et les propose à l\'administrateur')]
class ReleverTextesBannis extends Command
{
    public function handle(ClientPair $pairs): int
    {
        $jeton = config('bibliotheque.jeton_reseau');

        if (! is_string($jeton) || $jeton === '') {
            $this->components->error('BABEL_JETON_RESEAU est vide dans .env : impossible de relever les textes bannis des pairs.');

            return self::FAILURE;
        }

        $nouveaux = 0;

        // Seulement les pairs en ligne : inutile d'attendre 2 secondes un pair qu'on sait éteint.
        foreach (Bibliotheque::query()->where('est_locale', false)->where('etat', 'en_ligne')->orderBy('identifiant')->get() as $pair) {
            try {
                $textes = $pairs->textesBannis($pair, $jeton);
            } catch (ErreurApi) {
                $this->components->warn("{$pair->identifiant} : pas de réponse dans le contrat.");

                continue;
            }

            foreach ($textes as $texte) {
                $empreinte = hash('sha256', $texte['texte']);

                // Déjà connu (relevé avant, ou banni chez nous) : on ne le propose pas deux fois.
                if (TexteBanni::query()->where('empreinte', $empreinte)->exists()) {
                    continue;
                }

                TexteBanni::query()->create([
                    'texte' => $texte['texte'],
                    'empreinte' => $empreinte,
                    'motif' => $texte['motif'] !== null ? mb_substr($texte['motif'], 0, 500) : null,
                    'origine_id' => $pair->id,
                    // Jamais appliqué automatiquement : l'administrateur décide dans le back-office (A7).
                    'statut' => 'propose',
                ]);
                $nouveaux++;
            }
        }

        $this->components->info("{$nouveaux} texte(s) banni(s) proposé(s) à l'administrateur.");

        return self::SUCCESS;
    }
}
