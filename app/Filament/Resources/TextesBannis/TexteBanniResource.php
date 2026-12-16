<?php

namespace App\Filament\Resources\TextesBannis;

use App\Filament\Resources\TextesBannis\Pages\ListTextesBannis;
use App\Models\Adresse;
use App\Models\Bibliotheque;
use App\Models\TexteBanni;
use App\Moderation\TextesBannis;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Les textes bannis (A5 déclarer ou lever ; A6 publication au réseau, automatique ; A7
 * examiner ceux des pairs et décider). Bannir un texte ne masque aucune page : seulement ce
 * qui est publié vers les pages qui le contiennent.
 */
class TexteBanniResource extends Resource
{
    protected static ?string $model = TexteBanni::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedNoSymbol;

    protected static ?string $modelLabel = 'texte banni';

    protected static ?string $pluralModelLabel = 'textes bannis';

    protected static ?string $navigationLabel = 'Textes bannis';

    protected static ?string $slug = 'textes-bannis';

    protected static ?int $navigationSort = 3;

    public static function getNavigationBadge(): ?string
    {
        $proposes = TexteBanni::query()->where('statut', 'propose')->count();

        return $proposes > 0 ? (string) $proposes : null;
    }

    public static function table(Table $table): Table
    {
        $locale = fn (TexteBanni $record) => $record->origine_id === Bibliotheque::locale()->id;

        return $table
            ->defaultSort('cree_le', 'desc')
            // with('origine') : la bibliothèque d'origine de chaque ligne en une seule requête (anti N+1).
            ->modifyQueryUsing(fn (Builder $query) => $query->with('origine'))
            ->columns([
                TextColumn::make('texte')->wrap()->limit(160)->searchable(),
                // La notation pointée suit la relation : origine -> identifiant.
                TextColumn::make('origine.identifiant')->label('Banni par')->badge()
                    ->color(fn (TexteBanni $record) => $locale($record) ? 'primary' : 'gray'),
                TextColumn::make('statut')->badge()
                    ->formatStateUsing(fn (string $state) => match ($state) {
                        'applique' => 'appliqué',
                        'propose' => 'proposé',
                        default => 'rejeté ou levé',
                    })
                    ->color(fn (string $state) => match ($state) {
                        'applique' => 'danger',
                        'propose' => 'warning',
                        default => 'gray',
                    }),
                TextColumn::make('motif')->wrap()->limit(100)->placeholder('—'),
                TextColumn::make('pages_marquees')->label('Pages marquées')
                    ->getStateUsing(fn (TexteBanni $record) => Adresse::query()->where('texte_banni_id', $record->id)->count()),
                TextColumn::make('decide_le')->label('Décidé le')->dateTime('d/m/Y H:i')->placeholder('—')->sortable(),
            ])
            ->filters([
                SelectFilter::make('statut')->options(['applique' => 'Appliqué', 'propose' => 'Proposé', 'rejete' => 'Rejeté ou levé']),
                TernaryFilter::make('local')->label('Origine')
                    ->trueLabel('Bannis ici')->falseLabel('Relevés chez les pairs')
                    ->queries(
                        true: fn (Builder $q) => $q->where('origine_id', Bibliotheque::locale()->id),
                        false: fn (Builder $q) => $q->where('origine_id', '!=', Bibliotheque::locale()->id),
                    ),
            ])
            ->recordActions([
                ActionGroup::make([
                    // Les actions changent selon le statut (visible) : appliquer, rejeter une proposition,
                    // ou lever un bannissement.
                    Action::make('appliquer')
                        ->label('Appliquer chez nous')
                        ->icon(Heroicon::OutlinedCheck)
                        ->color('danger')
                        ->requiresConfirmation()
                        ->modalDescription('Ce qui est publié vers les pages qui contiennent ce texte ne sera plus montré au public. Les pages restent lisibles.')
                        ->visible(fn (TexteBanni $record) => $record->statut !== 'applique')
                        ->action(function (TexteBanni $record) {
                            app(TextesBannis::class)->appliquer($record);
                            Notification::make()->title('Texte banni appliqué.')->body('Les pages publiées sont revérifiées en tâche de fond.')->success()->send();
                        }),
                    Action::make('rejeter')
                        ->label('Rejeter la proposition')
                        ->icon(Heroicon::OutlinedXMark)
                        ->visible(fn (TexteBanni $record) => $record->statut === 'propose')
                        ->action(function (TexteBanni $record) {
                            app(TextesBannis::class)->rejeter($record);
                            Notification::make()->title('Proposition rejetée.')->success()->send();
                        }),
                    Action::make('lever')
                        ->label('Lever le bannissement')
                        ->icon(Heroicon::OutlinedArrowUturnLeft)
                        ->color('success')
                        ->requiresConfirmation()
                        ->modalDescription('Le texte n\'est plus banni ni publié au réseau ; ses pages sont revérifiées contre les autres textes bannis.')
                        ->visible(fn (TexteBanni $record) => $record->statut === 'applique')
                        ->action(function (TexteBanni $record) {
                            app(TextesBannis::class)->lever($record);
                            Notification::make()->title('Bannissement levé.')->success()->send();
                        }),
                ]),
            ]);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return ['index' => ListTextesBannis::route('/')];
    }
}
