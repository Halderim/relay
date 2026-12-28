<?php

namespace App\Providers\Filament;

use App\Http\Middleware\LogOutBannedMembers;
use App\Http\Middleware\RedirectToSetup;
use App\Http\Middleware\RequireTwoFactorForAdministrators;
use App\Http\Middleware\SetLocale;
use App\Settings\AppIcons;
use App\Settings\Branding;
use App\Settings\Setting;
use App\Settings\Settings;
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
 * The Admin Panel (ADR 0002). It has no login page of its own: guests are sent to
 * the chat client's Fortify login, and Member::canAccessPanel() decides who may enter.
 */
class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->brandName(fn (): string => app(Settings::class)->string(Setting::InstanceName))
            // The accent colour, if one is set; the logo replaces the name in the top bar.
            ->colors(fn (Branding $branding): array => [
                'primary' => $branding->accentColor() === null ? Color::Indigo : Color::generateV3Palette($branding->accentColor()),
            ])
            ->brandLogo(fn (Branding $branding): ?string => $branding->logoUrl())
            ->brandLogoHeight('2rem')
            ->favicon(fn (AppIcons $icons): string => $icons->faviconUrl() ?? '/favicon.svg')
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                LogOutBannedMembers::class,
                SetLocale::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                RedirectToSetup::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
                RequireTwoFactorForAdministrators::class,
            ]);
    }
}
