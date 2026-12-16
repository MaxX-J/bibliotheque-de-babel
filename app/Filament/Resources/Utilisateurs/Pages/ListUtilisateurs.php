<?php

namespace App\Filament\Resources\Utilisateurs\Pages;

use App\Filament\Resources\Utilisateurs\UtilisateurResource;
use Filament\Resources\Pages\ListRecords;

class ListUtilisateurs extends ListRecords
{
    // La page « liste » de la Resource : Filament fournit tout, il suffit de la relier.
    protected static string $resource = UtilisateurResource::class;
}
