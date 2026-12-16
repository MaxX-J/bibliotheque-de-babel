<?php

namespace App\Filament\Resources\Signalements;

use App\Filament\Resources\Signalements\Pages\ListSignalements;
use App\Models\Annotation;
use App\Models\Collection;
use App\Models\LienCourt;
use App\Models\Signalement;
use App\Models\Utilisateur;
use App\Moderation\Signalements;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Str;

/**
 * La file des signalements (A4) : masquer ou rétablir le contenu publié, ou rejeter le
 * signalement. On ne modère jamais une page, seulement ce qui est publié autour.
 */
class SignalementResource extends Resource
{
    protected static ?string $model = Signalement::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedFlag;

    protected static ?string $modelLabel = 'signalement';

    protected static ?string $navigationLabel = 'Signalements';

    protected static ?int $navigationSort = 2;

    // Le petit nombre à côté de « Signalements » dans le menu : ceux en attente.
    public static function getNavigationBadge(): ?string
    {
        $enAttente = Signalement::query()->where('statut', 'en_attente')->count();

        return $enAttente > 0 ? (string) $enAttente : null;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('cree_le', 'desc')
            ->columns([
                TextColumn::make('type')->label('Contenu')->badge()
                    // getStateUsing : une colonne calculée en PHP, qui n'existe pas dans la table.
                    ->getStateUsing(fn (Signalement $record) => match (true) {
                        $record->annotation_id !== null => 'annotation',
                        $record->collection_id !== null => 'collection',
                        default => 'lien court',
                    }),
                TextColumn::make('extrait')->label('Ce qui est signalé')->wrap()
                    ->getStateUsing(fn (Signalement $record) => self::extrait($record)),
                TextColumn::make('motif')->wrap()->limit(120),
                TextColumn::make('auteur')->label('Signalé par')
                    ->getStateUsing(fn (Signalement $record) => $record->auteur_id === null ? 'un visiteur' : (Utilisateur::query()->find($record->auteur_id)->pseudo ?? 'compte supprimé')),
                TextColumn::make('masque')->label('Contenu')->badge()
                    ->getStateUsing(fn (Signalement $record) => Signalements::cible($record)?->masque_le !== null ? 'masqué' : 'visible')
                    ->color(fn (string $state) => $state === 'masqué' ? 'danger' : 'success'),
                TextColumn::make('statut')->badge()
                    ->color(fn (string $state) => match ($state) {
                        'en_attente' => 'warning',
                        'traite' => 'success',
                        default => 'gray',
                    }),
                TextColumn::make('cree_le')->label('Le')->dateTime('d/m/Y H:i')->sortable(),
            ])
            ->filters([
                SelectFilter::make('statut')
                    ->options(['en_attente' => 'En attente', 'traite' => 'Traité', 'rejete' => 'Rejeté'])
                    // Par défaut, la liste montre les signalements à traiter.
                    ->default('en_attente'),
            ])
            ->recordActions([
                ActionGroup::make([
                    Action::make('masquer')
                        ->label('Masquer le contenu')
                        ->icon(Heroicon::OutlinedEyeSlash)
                        ->color('danger')
                        ->requiresConfirmation()
                        ->modalDescription('Le contenu n\'est plus montré au public. Les autres signalements en attente sur ce contenu sont traités avec celui-ci.')
                        ->visible(fn (Signalement $record) => Signalements::cible($record)?->masque_le === null)
                        ->action(function (Signalement $record) {
                            // app(...) : demande au conteneur de Laravel une instance du service.
                            app(Signalements::class)->masquer($record, auth()->user());
                            Notification::make()->title('Contenu masqué.')->success()->send();
                        }),
                    Action::make('retablir')
                        ->label('Rétablir le contenu')
                        ->icon(Heroicon::OutlinedEye)
                        ->color('success')
                        ->visible(fn (Signalement $record) => Signalements::cible($record)?->masque_le !== null)
                        ->action(function (Signalement $record) {
                            app(Signalements::class)->retablir($record, auth()->user());
                            Notification::make()->title('Contenu rétabli.')->success()->send();
                        }),
                    Action::make('rejeter')
                        ->label('Rejeter le signalement')
                        ->icon(Heroicon::OutlinedXMark)
                        ->color('gray')
                        ->visible(fn (Signalement $record) => $record->statut === 'en_attente')
                        ->action(function (Signalement $record) {
                            app(Signalements::class)->rejeter($record, auth()->user());
                            Notification::make()->title('Signalement rejeté.')->success()->send();
                        }),
                ]),
            ]);
    }

    private static function extrait(Signalement $signalement): string
    {
        $cible = Signalements::cible($signalement);

        return match (true) {
            $cible instanceof Annotation => '« '.Str::limit($cible->contenu, 140).' »',
            $cible instanceof Collection => 'Collection « '.$cible->nom.' »',
            $cible instanceof LienCourt => 'Lien /l/'.$cible->slug.($cible->collection_id !== null ? ' (collection)' : ''),
            default => '(contenu supprimé)',
        };
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return ['index' => ListSignalements::route('/')];
    }
}
