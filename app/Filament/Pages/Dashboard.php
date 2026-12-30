<?php

namespace App\Filament\Pages;

use Filament\Pages\Dashboard as BaseDashboard;

/**
 * The home page of every panel. It opens straight on its widgets: the menu
 * and the browser tab already say "Dashboard".
 */
class Dashboard extends BaseDashboard
{
    protected ?string $heading = '';
}
