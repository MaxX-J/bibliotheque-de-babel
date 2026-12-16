<?php

use App\Providers\AppServiceProvider;
use App\Providers\Filament\AdminPanelProvider;

// Les fournisseurs de services chargés au démarrage : notre configuration
// (AppServiceProvider) et le back-office Filament (AdminPanelProvider).
return [
    AppServiceProvider::class,
    AdminPanelProvider::class,
];
