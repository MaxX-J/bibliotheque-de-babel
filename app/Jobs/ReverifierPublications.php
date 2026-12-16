<?php

namespace App\Jobs;

use App\Models\Adresse;
use App\Moderation\VerificationTextesBannis;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Relit les pages désignées par ce qui est publié et marque celles qui contiennent un texte
 * banni appliqué (livrable 3, étape 2) : annotations publiques, pages de collections
 * publiques, liens courts. Une page d'une autre bibliothèque est lue chez elle ; si elle ne
 * répond pas, elle sera revue au passage suivant.
 */
// ShouldBeUnique : une seule copie de ce job dans la file à la fois, même si le
// planificateur le redépose alors que le précédent tourne encore.
class ReverifierPublications implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public function handle(VerificationTextesBannis $verification): void
    {
        Adresse::query()
            ->with('bibliotheque')
            ->whereNull('texte_banni_id')
            ->where(fn (Builder $publiees) => $publiees
                // Sous-requêtes SQL : les adresses utilisées par une annotation publique, une page de
                // collection publique ou un lien court. Rien n'est chargé en PHP avant le each().
                ->whereIn('id', fn ($q) => $q->select('adresse_id')->from('annotations')->where('est_publique', true))
                ->orWhereIn('id', fn ($q) => $q->select('adresse_id')->from('collection_pages')
                    ->whereIn('collection_id', fn ($c) => $c->select('id')->from('collections')->where('est_publique', true)))
                ->orWhereIn('id', fn ($q) => $q->select('adresse_id')->from('liens_courts')->whereNotNull('adresse_id')))
            ->orderBy('id')
            // each() lit les lignes par paquets (1 000 par défaut) : la mémoire reste faible même
            // avec beaucoup d'adresses. D'où le orderBy('id'), qui garde des paquets stables.
            ->each(fn (Adresse $adresse) => $verification->verifier($adresse));
    }
}
