<?php

namespace App\Console\Commands;

use App\Models\Announcement;
use App\Models\Event;
use Illuminate\Console\Command;
use Storyfeed\Facades\Storyfeed;
use Storyfeed\Models\Activity;

/**
 * Nothing is saved when a scheduled event or news item goes live, so no model
 * event can tell that story. This looks for the ones whose time has come.
 */
class AnnounceScheduledContent extends Command
{
    protected $signature = 'community:announce-scheduled';

    protected $description = 'Tell the activity feed about scheduled events and news that are now live';

    public function handle(): int
    {
        foreach ([Event::class, Announcement::class] as $model) {
            // Removed stories count, so one that staff took out does not come back.
            $told = fn (string $verb) => Activity::withTrashed()
                ->where('verb', $verb)
                ->where('object_type', (new $model)->getMorphClass())
                ->whereNotNull('object_id')
                ->select('object_id');

            $model::query()->published()
                ->whereIn('id', $told('schedule'))
                ->whereNotIn('id', $told('publish'))
                ->get()
                ->each(fn (Event|Announcement $content) => Storyfeed::activity()->anonymously()
                    ->action('publish', $content)
                    ->publishedAt($content->published_at)
                    ->publish());
        }

        return self::SUCCESS;
    }
}
