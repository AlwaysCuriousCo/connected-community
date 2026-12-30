<?php

namespace App\Events;

use App\Models\Announcement;
use App\Models\Event;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Storyfeed\Contracts\PublishesToFeed;
use Storyfeed\Facades\Storyfeed;
use Storyfeed\PendingActivity;

/**
 * An event or announcement left draft: live now, or scheduled for later.
 */
class ContentPublished implements PublishesToFeed, ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public Event|Announcement $content) {}

    public function toFeedActivity(): ?PendingActivity
    {
        return Storyfeed::activity()->action($this->content->published_at->isFuture() ? 'schedule' : 'publish', $this->content);
    }
}
