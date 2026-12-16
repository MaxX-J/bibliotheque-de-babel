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
// Une Resource Filament = un écran d'administration pour un modèle (ici Utilisateur) :
// un tableau avec colonnes, filtres et actions, construit en PHP, sans HTML à écrire.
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
                // searchable : champ de recherche ; sortable : tri en cliquant sur l'en-tête.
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
                // Filtre à trois choix : tous, oui, non. queries() dit quel where ajouter pour chacun.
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
                        // Une fenêtre de confirmation avant une action dangereuse.
                        ->requiresConfirmation()
                        ->modalDescription('Le compte ne pourra plus se connecter, et ses sessions ouvertes sont fermées.')
                        // Un administrateur ne peut pas se suspendre lui-même. is() compare deux modèles (même table, même id).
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
    // Le travail est dans App\Administration\Comptes ; ici on affiche seulement une notification
    // de réussite ou l'erreur levée (par exemple : un administrateur qui voudrait se supprimer lui-même).
    private static function agir(callable $action, string $succes): void
    {
        try {
            $action(app(Comptes::class));
            Notification::make()->title($succes)->success()->send();
        } catch (RuntimeException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
        }
    }

    // Pas de bouton « Créer » : les comptes se créent par l'inscription.
    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return ['index' => ListUtilisateurs::route('/')];
    }
}
