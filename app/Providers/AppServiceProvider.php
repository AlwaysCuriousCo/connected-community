<?php

namespace App\Providers;

use App\Http\Middleware\GuardImpersonation;
use App\Http\Middleware\SignOutSuspendedUsers;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Panel;
use Filament\Support\Facades\FilamentColor;
use Filament\View\PanelsRenderHook;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Panels do not use the web middleware group. Set before they are built.
        Panel::configureUsing(fn (Panel $panel) => $panel
            ->middleware([GuardImpersonation::class, SignOutSuspendedUsers::class])
            ->renderHook(PanelsRenderHook::BODY_END, fn () => view('filament.impersonation-bar')));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // For Filament forms on the public site; panels set their own.
        FilamentColor::register(['primary' => config('brand.colors.brand')]);

        // Filament defaults uploads to the private local disk. Every image
        // here is shown on a page, so use the public or cloud media disk.
        SpatieMediaLibraryFileUpload::configureUsing(
            fn (SpatieMediaLibraryFileUpload $upload) => $upload->disk(config('media-library.disk_name')),
        );
    }
}
