<?php

namespace App\Providers\Filament;

use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/**
 * Le back-office de l'administrateur (stories A1 à A11), servi par le serveur et séparé de
 * l'application web des visiteurs (livrable 4, choix 9). Hors contrat d'API.
 */
class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            // Le back-office est servi sous /admin, avec sa propre page de connexion (->login()).
            ->path('admin')
            ->login()
            ->brandName('Babel · back-office')
            ->colors(['primary' => Color::Sky])
            // discover… : Filament charge seul toutes les Resources, Pages et Widgets de ces dossiers.
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([Dashboard::class])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            // Les middlewares du web classique : cookies chiffrés, session, protection CSRF
            // (PreventRequestForgery). Le back-office se connecte par SESSION, l'API par JETON.
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            // Connexion obligatoire ; ensuite Utilisateur::canAccessPanel() vérifie le Gate
            // « administrer » (admin et pas suspendu).
            ->authMiddleware([Authenticate::class]);
    }
}
