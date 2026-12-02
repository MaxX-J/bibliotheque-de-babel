<?php

namespace App\Filament\Resources\Utilisateurs;

use App\Administration\Comptes;
use App\Filament\Resources\Utilisateurs\Pages\ListUtilisateurs;
use App\Models\Utilisateur;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use RuntimeException;

/**
 * Les comptes (A1 voir et filtrer, A2 suspendre, rétablir ou supprimer, A3 promouvoir).
 * Pas de création ni de modification ici : un membre s'inscrit lui-même.
 */
class UtilisateurResource extends Resource
{
    protected static ?string $model = Utilisateur::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static ?string $modelLabel = 'compte';

    protected static ?string $pluralModelLabel = 'comptes';

    protected static ?string $navigationLabel = 'Comptes';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'pseudo';

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('cree_le', 'desc')
            ->columns([
                TextColumn::make('pseudo')->searchable()->sortable(),
                TextColumn::make('email')->searchable()->sortable()->copyable(),
                TextColumn::make('role')->label('Rôle')->badge()
                    ->color(fn (string $state) => $state === 'admin' ? 'warning' : 'gray'),
                IconColumn::make('suspendu_le')->label('Suspendu')->boolean()
                    ->getStateUsing(fn (Utilisateur $record) => $record->estSuspendu()),
                TextColumn::make('derniere_connexion_le')->label('Dernière connexion')->since()->sortable()->placeholder('jamais'),
                TextColumn::make('cree_le')->label('Inscrit le')->dateTime('d/m/Y H:i')->sortable(),
            ])
            ->filters([
                SelectFilter::make('role')->label('Rôle')->options(['membre' => 'Membre', 'admin' => 'Administrateur']),
                TernaryFilter::make('suspendu')->label('Suspendu')
                    ->queries(
                        true: fn (Builder $q) => $q->whereNotNull('suspendu_le'),
                        false: fn (Builder $q) => $q->whereNull('suspendu_le'),
                    ),
            ])
            ->recordActions([
                ActionGroup::make([
                    Action::make('suspendre')
                        ->label('Suspendre')
                        ->icon(Heroicon::OutlinedNoSymbol)
                        ->color('danger')
                        ->requiresConfirmation()
                        ->modalDescription('Le compte ne pourra plus se connecter, et ses sessions ouvertes sont fermées.')
                        ->visible(fn (Utilisateur $record) => ! $record->estSuspendu() && ! $record->is(auth()->user()))
                        ->action(fn (Utilisateur $record) => self::agir(fn (Comptes $c) => $c->suspendre($record, auth()->user()), 'Compte suspendu.')),
                    Action::make('retablir')
                        ->label('Rétablir')
                        ->icon(Heroicon::OutlinedArrowUturnLeft)
                        ->color('success')
                        ->visible(fn (Utilisateur $record) => $record->estSuspendu())
                        ->action(fn (Utilisateur $record) => self::agir(fn (Comptes $c) => $c->retablir($record), 'Compte rétabli.')),
                    Action::make('promouvoir')
                        ->label('Promouvoir administrateur')
                        ->icon(Heroicon::OutlinedShieldCheck)
                        ->color('warning')
                        ->requiresConfirmation()
                        ->visible(fn (Utilisateur $record) => ! $record->estAdmin())
                        ->action(fn (Utilisateur $record) => self::agir(fn (Comptes $c) => $c->promouvoir($record), 'Compte promu administrateur.')),
                    Action::make('supprimer')
                        ->label('Supprimer')
                        ->icon(Heroicon::OutlinedTrash)
                        ->color('danger')
                        ->requiresConfirmation()
                        ->modalDescription('Ses marque-pages, collections, annotations, votes, recherches et liens courts sont effacés. Ses signalements restent, sans auteur.')
                        ->visible(fn (Utilisateur $record) => ! $record->is(auth()->user()))
                        ->action(fn (Utilisateur $record) => self::agir(fn (Comptes $c) => $c->supprimer($record, auth()->user()), 'Compte supprimé.')),
                ]),
            ]);
    }

    /**
     * @param  callable(Comptes): void  $action
     */
    private static function agir(callable $action, string $succes): void
    {
        try {
            $action(app(Comptes::class));
            Notification::make()->title($succes)->success()->send();
        } catch (RuntimeException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
        }
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return ['index' => ListUtilisateurs::route('/')];
    }
}
