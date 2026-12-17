<?php

namespace App\Filament\Widgets;

use App\Models\ActiviteJour;
use App\Models\Bibliotheque;
use App\Models\Signalement;
use App\Models\Utilisateur;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * Les statistiques de la bibliothèque (A11). Des compteurs par jour (règle 21) : aucune
 * donnée personnelle, aucune ligne par page lue.
 */
class StatistiquesBibliotheque extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    protected function getStats(): array
    {
        // Les 7 derniers jours de compteurs (une ligne par jour au plus).
        $semaine = ActiviteJour::query()->where('jour', '>=', now()->subDays(6)->toDateString())->orderBy('jour')->get();
        // 7 valeurs, de J-6 à aujourd'hui, avec 0 pour un jour sans ligne : c'est le petit
        // graphique de chaque carte.
        $parJour = fn (string $compteur) => collect(range(6, 0))
            ->map(fn (int $i) => (int) $semaine->firstWhere('jour', now()->subDays($i)->startOfDay())?->{$compteur})
            ->all();
        $enAttente = Signalement::query()->where('statut', 'en_attente')->count();
        $pairsEnLigne = Bibliotheque::query()->where('est_locale', false)->where('etat', 'en_ligne')->count();

        return [
            // Membres « actifs » : connectés dans les 30 derniers jours (derniere_connexion_le).
            Stat::make('Comptes', Utilisateur::query()->count())
                ->description(Utilisateur::query()->where('derniere_connexion_le', '>=', now()->subDays(30))->count().' actifs sur 30 jours'),
            Stat::make('Pages lues, 7 jours', array_sum($parJour('pages_lues')))
                ->description((int) ActiviteJour::query()->sum('pages_lues').' depuis l\'ouverture')
                ->chart($parJour('pages_lues')),
            Stat::make('Recherches, 7 jours', array_sum($parJour('recherches')))
                ->description((int) ActiviteJour::query()->sum('recherches').' depuis l\'ouverture')
                ->chart($parJour('recherches')),
            Stat::make('Signalements en attente', $enAttente)
                ->color($enAttente > 0 ? 'warning' : 'success'),
            Stat::make('Pairs en ligne', $pairsEnLigne)
                ->description(Bibliotheque::query()->where('est_locale', false)->count().' bibliothèques connues'),
        ];
    }
}
