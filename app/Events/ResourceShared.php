<?php

namespace App\Events;

use App\Models\LibraryItem;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Storyfeed\Contracts\PublishesToFeed;
use Storyfeed\Facades\Storyfeed;
use Storyfeed\PendingActivity;

/**
 * A resource was sent in for review, or entered the library.
 */
class ResourceShared implements PublishesToFeed, ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public LibraryItem $resource) {}

    public function toFeedActivity(): ?PendingActivity
    {
        return $this->resource->isApproved()
            ? Storyfeed::activity()->action('approve', $this->resource)
            : Storyfeed::activity()->by($this->resource->submitter)->action('submit', $this->resource);
    }
}
