<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\User;

/**
 * Who may edit pages, on the public site and in the community panel. By role
 * and not by panel access, which can also be given to people who only look
 * after part of the community.
 */
class PagePolicy
{
    public function update(User $user): bool
    {
        return ! $user->isSuspended() && $user->hasAnyRole(Role::panels()['community']);
    }
}
