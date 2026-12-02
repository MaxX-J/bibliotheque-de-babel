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
class ReverifierPublications implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public function handle(VerificationTextesBannis $verification): void
    {
        Adresse::query()
            ->with('bibliotheque')
            ->whereNull('texte_banni_id')
            ->where(fn (Builder $publiees) => $publiees
                ->whereIn('id', fn ($q) => $q->select('adresse_id')->from('annotations')->where('est_publique', true))
                ->orWhereIn('id', fn ($q) => $q->select('adresse_id')->from('collection_pages')
                    ->whereIn('collection_id', fn ($c) => $c->select('id')->from('collections')->where('est_publique', true)))
                ->orWhereIn('id', fn ($q) => $q->select('adresse_id')->from('liens_courts')->whereNotNull('adresse_id')))
            ->orderBy('id')
            ->each(fn (Adresse $adresse) => $verification->verifier($adresse));
    }
}
