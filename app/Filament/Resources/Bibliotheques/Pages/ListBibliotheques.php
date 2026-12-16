<?php

namespace App\Filament\Resources\Bibliotheques\Pages;

use App\Filament\Resources\Bibliotheques\BibliothequeResource;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Artisan;

class ListBibliotheques extends ListRecords
{
    protected static string $resource = BibliothequeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('annoncer')
                ->label('S\'annoncer à l\'annuaire')
                ->icon(Heroicon::OutlinedArrowPath)
                ->action(function () {
                    // Le même travail que le planificateur, à la demande de l'administrateur.
                    $code = Artisan::call('bibliotheque:annoncer');
                    $sortie = trim(preg_replace('/\s+/', ' ', Artisan::output()));

                    Notification::make()->title($code === 0 ? 'Annonce acceptée' : 'Annonce refusée')->body($sortie)
                        ->{$code === 0 ? 'success' : 'danger'}()->send();
                }),
        ];
    }
}
