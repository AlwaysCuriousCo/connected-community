<?php

namespace App\Filament\Finance\Concerns;

use App\Support\Finance;
use Filament\Facades\Filament;

/**
 * Finance resources are registered in both the admin and the finance panel,
 * because panels are built before settings can be read. This opens them only
 * in the one that is in use.
 */
trait InFinancePanel
{
    public static function canAccess(): bool
    {
        return Filament::getCurrentPanel()?->getId() === Finance::panel() && parent::canAccess();
    }
}
