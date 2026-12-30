<?php

namespace App\Filament\Community\Concerns;

use App\Models\User;

/**
 * Closes a resource or page to location managers, who share this panel but
 * only look after their own locations and events. Use it on everything else.
 */
trait ForCommunityManagers
{
    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->managesCommunity() && parent::canAccess();
    }
}
