<?php

namespace App\Filament\Resources\Bibliotheques;

use App\Filament\Resources\Bibliotheques\Pages\ListBibliotheques;
use App\Models\Bibliotheque;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/**
 * L'état du réseau (A9) : le lien avec l'annuaire, les bibliothèques qui répondent, celles
 * dont la clé a changé (les adresses enregistrées vers elles ne désignent plus les mêmes textes).
 */
class BibliothequeResource extends Resource
{
    protected static ?string $model = Bibliotheque::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedGlobeAlt;

    protected static ?string $modelLabel = 'bibliothèque';

    protected static ?string $navigationLabel = 'Réseau';

    protected static ?int $navigationSort = 4;

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('est_locale', 'desc')
            ->columns([
                TextColumn::make('identifiant')->searchable()->sortable()->weight('bold')
                    ->description(fn (Bibliotheque $record) => $record->est_locale ? 'notre bibliothèque' : null),
                TextColumn::make('nom')->searchable(),
                TextColumn::make('etat')->label('État')->badge()
                    ->formatStateUsing(fn (string $state) => str_replace('_', ' ', $state))
                    ->color(fn (string $state) => match ($state) {
                        'en_ligne' => 'success',
                        'hors_ligne' => 'danger',
                        default => 'gray',
                    }),
                // Tenu par ClientPair : à 3, le pair passe hors ligne.
                TextColumn::make('echecs_consecutifs')->label('Échecs de suite')->sortable(),
                TextColumn::make('dernier_contact_le')->label('Dernier contact')->since()->placeholder('jamais')->sortable(),
                TextColumn::make('vue_annuaire_le')->label('Vue dans l\'annuaire')->since()->placeholder('jamais')->sortable(),
                // Une icône rouge si la clé du pair a changé : ses anciennes adresses ne désignent plus
                // les mêmes pages (A9).
                IconColumn::make('cle_changee_le')->label('Clé changée')->boolean()
                    ->getStateUsing(fn (Bibliotheque $record) => $record->cle_changee_le !== null)
                    ->trueColor('danger')->falseColor('gray')
                    ->tooltip(fn (Bibliotheque $record) => $record->cle_changee_le?->format('d/m/Y H:i')),
                TextColumn::make('url_actuelle')->label('URL')->limit(40)->copyable()->toggleable(),
                TextColumn::make('empreinte_cle')->label('Empreinte de clé')->limit(16)->copyable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('etat')->label('État')->options(['en_ligne' => 'En ligne', 'hors_ligne' => 'Hors ligne', 'inconnu' => 'Inconnu']),
            ]);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return ['index' => ListBibliotheques::route('/')];
    }
}
