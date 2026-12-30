<?php

namespace App\Policies;

use App\Models\User;

/**
 * Who may edit pages, on the public site and in the community panel. Not
 * location managers, who share that panel for their own events.
 */
class PagePolicy
{
    public function update(User $user): bool
    {
        return $user->managesCommunity();
    }
}
