<?php

namespace App\Filament\Widgets;

use App\Models\Adresse;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Support\Facades\DB;

/**
 * Les pages les plus partagées (A11) : visites cumulées des liens courts qui les visent.
 */
class PagesLesPlusPartagees extends TableWidget
{
    protected static ?int $sort = 2;

    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        // Par page : la somme des visites de ses liens courts et le nombre de liens.
        $visites = DB::table('liens_courts')
            ->select('adresse_id', DB::raw('SUM(visites) AS visites'), DB::raw('COUNT(*) AS liens'))
            ->whereNotNull('adresse_id')
            ->groupBy('adresse_id');

        return $table
            ->heading('Pages les plus partagées')
            ->query(fn () => Adresse::query()
                ->with('bibliotheque')
                ->select('adresses.*', 'partages.visites', 'partages.liens')
                // JOIN (et non LEFT JOIN) : seulement les pages qui ont au moins un lien court.
                ->joinSub($visites, 'partages', 'partages.adresse_id', '=', 'adresses.id')
                ->orderByDesc('partages.visites')
                ->orderByDesc('partages.liens'))
            ->paginated([5, 10, 25])
            ->defaultPaginationPageOption(5)
            ->columns([
                TextColumn::make('adresse')->label('Page ou livre')
                    ->getStateUsing(fn (Adresse $record) => $record->ecriture())
                    ->limit(48)->copyable()->tooltip(fn (Adresse $record) => $record->ecriture()),
                TextColumn::make('bibliotheque.identifiant')->label('Bibliothèque')->badge(),
                TextColumn::make('liens')->label('Liens courts'),
                TextColumn::make('visites')->label('Visites'),
            ]);
    }
}
