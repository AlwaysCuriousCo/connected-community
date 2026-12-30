<?php

namespace App\Policies;

use App\Models\Location;
use App\Models\User;

/**
 * Location managers edit the locations they were added to. Adding and
 * deleting locations, and choosing their managers, is for community managers.
 */
class LocationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->managesEvents();
    }

    public function view(User $user, Location $location): bool
    {
        return $this->update($user, $location);
    }

    public function create(User $user): bool
    {
        return $user->managesCommunity();
    }

    public function update(User $user, Location $location): bool
    {
        return $user->managesLocation($location->getKey());
    }

    public function delete(User $user, Location $location): bool
    {
        return $user->managesCommunity();
    }

    public function deleteAny(User $user): bool
    {
        return $user->managesCommunity();
    }

    public function manageManagers(User $user): bool
    {
        return $user->managesCommunity();
    }
}
