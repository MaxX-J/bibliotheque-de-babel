<?php

namespace App\Filament\Resources\Signalements\Pages;

use App\Filament\Resources\Signalements\SignalementResource;
use Filament\Resources\Pages\ListRecords;

class ListSignalements extends ListRecords
{
    // La page « liste » de la Resource : Filament fournit tout, il suffit de la relier.
    protected static string $resource = SignalementResource::class;
}
