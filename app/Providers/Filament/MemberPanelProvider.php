<?php

namespace App\Providers\Filament;

use AlwaysCurious\FilamentFluxTheme\FluxTheme;
use App\Filament\Member\Auth\AcceptInvitation;
use App\Filament\Member\Auth\EditProfile;
use App\Support\PanelLinks;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\View\PanelsRenderHook;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class MemberPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('member')
            ->path('member')
            ->default()
            ->login()
            ->registration()
            ->passwordReset()
            ->emailVerification()
            ->profile(EditProfile::class, isSimple: false)
            ->livewireComponents([AcceptInvitation::class])
            ->routes(fn () => Route::get('/invitation', AcceptInvitation::class)->middleware('signed')->name('invitation'))
            ->brandName(config('app.name').' · Members')
            ->viteTheme('resources/css/filament/theme.css')
            ->plugin(FluxTheme::make()->accent('blue'))
            ->renderHook(PanelsRenderHook::AUTH_LOGIN_FORM_AFTER, fn () => view('filament.member.sign-in-options', ['signIn' => true]))
            ->renderHook(PanelsRenderHook::AUTH_REGISTER_FORM_AFTER, fn () => view('filament.member.sign-in-options', ['signIn' => false]))
            ->databaseNotifications()
            ->databaseNotificationsPolling(null)
            ->bootUsing(PanelLinks::addToUserMenu(...))
            ->discoverResources(in: app_path('Filament/Member/Resources'), for: 'App\Filament\Member\Resources')
            ->discoverPages(in: app_path('Filament/Member/Pages'), for: 'App\Filament\Member\Pages')
            ->discoverWidgets(in: app_path('Filament/Member/Widgets'), for: 'App\Filament\Member\Widgets')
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
            ->authMiddleware([
                Authenticate::class,
            ])
            // After the theme plugin, so the community's own shades win.
            ->colors(['primary' => config('brand.colors.brand')]);
    }
}
