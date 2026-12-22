<?php

namespace App\Providers\Filament;

use App\Filament\Support\InitialsAvatarProvider;
use App\Filament\Widgets\AiUsageStats;
use App\Filament\Widgets\CommercialStats;
use App\Filament\Widgets\PipelineChart;
use App\Filament\Widgets\SalesChart;
use App\Http\Controllers\InboxSyncController;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Widgets\AccountWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/**
 * Espace d'administration web de CODYNG (/admin).
 *
 * Accès : super administrateur, administrateur et responsable commercial
 * (voir User::canAccessPanel). Chaque ressource est protégée par une
 * policy ; le mode strict refuse toute action sans règle explicite.
 */
class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->login()
            ->profile(isSimple: false)
            ->brandName('CODYNG Admin')
            ->defaultAvatarProvider(InitialsAvatarProvider::class)
            ->favicon(asset('favicon.ico'))
            ->colors([
                'primary' => Color::hex('#14804A'),
                'warning' => Color::hex('#E0A100'),
                'gray' => Color::Slate,
            ])
            ->strictAuthorization()
            ->sidebarCollapsibleOnDesktop()
            ->navigationGroups([
                NavigationGroup::make('Agent client'),
                NavigationGroup::make('Commercial'),
                NavigationGroup::make('Catalogue'),
                NavigationGroup::make('Intelligence artificielle'),
                NavigationGroup::make('Administration'),
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->widgets([
                AccountWidget::class,
                CommercialStats::class,
                SalesChart::class,
                PipelineChart::class,
                AiUsageStats::class,
            ])
            ->middleware([
                DisableBladeIconComponents::class,
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                AuthenticateSession::class,
                SubstituteBindings::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authenticatedRoutes(fn () => Route::post('inbox/sync', InboxSyncController::class)->name('inbox.sync'))
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}
