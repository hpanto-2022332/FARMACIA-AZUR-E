<?php

namespace App\Providers\Filament;

use App\Filament\Pages\Auth\EditProfile;
use App\Filament\Pages\Auth\Login;
use App\Filament\Pages\Dashboard;
use App\Filament\Widgets\LowStockAlertsTable;
use App\Filament\Widgets\PharmacyInventoryStatsOverview;
use App\Filament\Widgets\UserSessionOverviewWidget;
use App\Filament\Widgets\WeeklySalesOverviewChart;
use Filament\Auth\MultiFactor\Email\EmailAuthentication;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Illuminate\Contracts\View\View;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        $panel = $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->spa()
            ->brandName('Farmacia AZUR-E S.A.')
            ->brandLogo(fn (): string => '/images/logo-light.svg')
            ->darkModeBrandLogo(fn (): string => '/images/logo-dark.svg')
            ->brandLogoHeight('2.5rem')
            ->favicon('/favicon.svg?v=2')
            ->font('Plus Jakarta Sans')
            ->login(Login::class)
            ->profile(EditProfile::class, isSimple: false);

        if (config('auth.email_password_reset_enabled', false)) {
            $panel->passwordReset();
        }

        if (config('auth.email_2fa_enabled', false)) {
            $panel->multiFactorAuthentication([
                EmailAuthentication::make(),
            ], isRequired: false);
        }

        return $panel
            ->colors([
                'primary' => Color::hex('#386DC3'),
                'info' => Color::hex('#349AC8'),
                'success' => Color::hex('#10B981'),
                'warning' => Color::hex('#F59E0B'),
                'danger' => Color::hex('#EF4444'),
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([
                UserSessionOverviewWidget::class,
                PharmacyInventoryStatsOverview::class,
                WeeklySalesOverviewChart::class,
                LowStockAlertsTable::class,
            ])
            ->renderHook(
                PanelsRenderHook::HEAD_END,
                fn (): View => view('filament.components.brand-styles'),
            )
            ->renderHook(
                PanelsRenderHook::AUTH_LOGIN_FORM_AFTER,
                fn (): View => view('filament.components.login-password-help'),
            )
            ->renderHook(
                PanelsRenderHook::SIDEBAR_NAV_START,
                fn (): View => view('filament.components.sidebar-branch-switcher'),
            )
            ->renderHook(
                PanelsRenderHook::PAGE_HEADER_ACTIONS_BEFORE,
                fn (): View => view('filament.components.page-help-button'),
            )
            ->renderHook(
                PanelsRenderHook::PAGE_HEADER_WIDGETS_BEFORE,
                fn (): View => view('filament.components.page-help-banner'),
            )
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
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}
