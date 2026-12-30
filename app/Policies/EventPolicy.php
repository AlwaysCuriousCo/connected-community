<?php

namespace App\Policies;

use App\Models\Event;
use App\Models\User;

/**
 * Who may manage events in the community panel. Reading published events on
 * the public site is not decided here; see Event::detailsVisibleTo().
 */
class EventPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->managesEvents();
    }

    public function view(User $user, Event $event): bool
    {
        return $this->update($user, $event);
    }

    public function create(User $user): bool
    {
        return $user->managesEvents();
    }

    public function update(User $user, Event $event): bool
    {
        return $user->managesLocation($event->location_id);
    }

    public function delete(User $user, Event $event): bool
    {
        return $this->update($user, $event);
    }

    /** Bulk actions only reach the records EventResource lists for this user. */
    public function deleteAny(User $user): bool
    {
        return $user->managesEvents();
    }
}
