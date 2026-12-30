<?php

namespace App\Providers;

use Filament\Panel;
use Illuminate\Support\ServiceProvider;

class BrandServiceProvider extends ServiceProvider
{
    /** Every panel wears the community's logo and favicon. */
    public function register(): void
    {
        $this->app->resolving(Panel::class, fn (Panel $panel) => $panel
            ->brandLogo(fn () => view('filament.brand'))
            ->brandLogoHeight('2.75rem')
            ->favicon(fn () => asset(config('brand.icon'))));
    }
}
