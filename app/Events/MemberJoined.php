<?php

namespace App\Events;

use App\Models\User;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Storyfeed\Contracts\PublishesToFeed;
use Storyfeed\Facades\Storyfeed;
use Storyfeed\PendingActivity;

/**
 * Someone verified their email address, which is what makes them a member.
 */
class MemberJoined implements PublishesToFeed, ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public User $member) {}

    public function toFeedActivity(): ?PendingActivity
    {
        return Storyfeed::activity('join')->by($this->member);
    }
}
