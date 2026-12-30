<?php

namespace App\Models\Concerns;

use App\Events\ContentPublished;

/**
 * Dispatches ContentPublished when published_at is first filled in. Moving
 * the date afterwards is an edit, not news.
 */
trait AnnouncesPublishing
{
    protected static function bootAnnouncesPublishing(): void
    {
        static::created(function (self $content): void {
            if ($content->published_at !== null) {
                ContentPublished::dispatch($content);
            }
        });

        static::updated(function (self $content): void {
            if ($content->published_at !== null && $content->getOriginal('published_at') === null) {
                ContentPublished::dispatch($content);
            }
        });
    }
}
