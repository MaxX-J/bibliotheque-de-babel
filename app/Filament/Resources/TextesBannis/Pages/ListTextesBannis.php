<?php

namespace App\Filament\Resources\TextesBannis\Pages;

use App\Filament\Resources\TextesBannis\TexteBanniResource;
use App\Moderation\TextesBannis;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Artisan;
use RuntimeException;

class ListTextesBannis extends ListRecords
{
    protected static string $resource = TexteBanniResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('declarer')
                ->label('Déclarer un texte banni')
                ->icon(Heroicon::OutlinedPlus)
                // Le formulaire de la fenêtre : un texte obligatoire et un motif facultatif.
                ->schema([
                    Textarea::make('texte')->label('Texte à bannir')->required()->rows(4)
                        ->helperText('Il sera normalisé (minuscules, sans accents ni ponctuation hors virgule et point).'),
                    Textarea::make('motif')->label('Motif, pour aider les autres bibliothèques à décider')->maxLength(500)->rows(2),
                ])
                ->action(function (array $data) {
                    try {
                        $texte = app(TextesBannis::class)->declarer($data['texte'], $data['motif'] ?? null);
                        Notification::make()->title('Texte banni : « '.$texte->texte.' »')->body('Il est publié aux bibliothèques du réseau (jeton réseau).')->success()->send();
                    } catch (RuntimeException $e) {
                        Notification::make()->title($e->getMessage())->danger()->send();
                    }
                }),
            Action::make('relever')
                ->label('Relever chez les pairs')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('gray')
                ->action(function () {
                    // Artisan::call lance la commande depuis le code ; Artisan::output() lit ce qu'elle a affiché.
                    $code = Artisan::call('bibliotheque:relever-textes-bannis');
                    $sortie = trim(Artisan::output());

                    Notification::make()->title($code === 0 ? 'Relevé terminé' : 'Relevé impossible')->body($sortie)
                        ->{$code === 0 ? 'success' : 'danger'}()->send();
                }),
        ];
    }
}
