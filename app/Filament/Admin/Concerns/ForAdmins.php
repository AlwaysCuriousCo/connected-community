<?php

namespace App\Filament\Admin\Concerns;

use App\Models\User;

/**
 * Closes a resource or page to treasurers, who share this panel while there
 * is no separate finance panel. Use it on everything else in the panel.
 */
trait ForAdmins
{
    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->isActiveAdmin() && parent::canAccess();
    }
}
