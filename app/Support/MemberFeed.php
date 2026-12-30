<?php

namespace App\Support;

use App\Enums\Feature;
use App\Filament\Member\Resources\Directory\DirectoryResource;
use App\Models\Announcement;
use App\Models\Event;
use App\Models\LibraryItem;
use App\Models\Registration;
use App\Models\User;
use App\States\Registration\Attended;
use App\States\Registration\Confirmed;
use Illuminate\Database\Eloquent\Builder;
use Storyfeed\Feed;
use Storyfeed\FeedBuilder;
use Storyfeed\Models\Activity;
use Storyfeed\Models\Builders\ActivityBuilder;

/**
 * The activity feed as one member may see it: nothing they could not find
 * elsewhere on the site. It asks the records as they are now, so a story goes
 * away when its event is unpublished or its person leaves the directory.
 *
 * Waitlists, cancellations, pending resources and what staff did for someone
 * are never in it. People who are not in the directory are never named; see
 * User::feedMedia().
 *
 * Always enter through visibleTo(). make() alone does not know who is asking.
 */
class MemberFeed extends Feed
{
    public function define(FeedBuilder $feed): void
    {
        $feed->only(['publish', 'approve', 'join', 'register']);
    }

    public static function visibleTo(User $viewer): FeedBuilder
    {
        return self::make()
            ->hide(Event::class, fn (Builder $query) => $query->whereNotIn('id', Event::query()->published()->select('id')))
            ->hide(Announcement::class, fn (Builder $query) => $query->whereNotIn('id', Announcement::query()->published()->visibleTo($viewer)->select('id')))
            ->hide(LibraryItem::class, fn (Builder $query) => $query->whereNotIn('id', LibraryItem::query()->visibleTo($viewer)->select('id')))
            ->query(function (ActivityBuilder $query) use ($viewer): void {
                $query->whereIn('verb', ['publish', 'approve']);

                if (DirectoryResource::isOpenTo($viewer)) {
                    $query->orWhere(fn (ActivityBuilder $query) => $query
                        ->where('verb', 'join')
                        ->tap(self::byListedMember(...)));
                }

                if (Feature::Attendees->enabled() && $viewer->isMember()) {
                    $query->orWhere(fn (ActivityBuilder $query) => $query
                        ->where('verb', 'register')
                        ->where('object_type', (new Event)->getMorphClass())
                        ->tap(self::byListedMember(...))
                        ->whereExists(self::seatStillHeld()));
                }
            });
    }

    private static function byListedMember(ActivityBuilder $query): void
    {
        $query->where('actor_type', (new User)->getMorphClass())
            ->whereIn('actor_id', User::query()->inDirectory()->select('id'));
    }

    /**
     * The event page names people while they are coming, not after they cancel.
     *
     * @return Builder<Registration>
     */
    private static function seatStillHeld(): Builder
    {
        $activities = (new Activity)->getTable();

        return Registration::query()
            ->whereColumn('registrations.user_id', "{$activities}.actor_id")
            ->whereColumn('registrations.event_id', "{$activities}.object_id")
            ->whereState('state', [Confirmed::class, Attended::class]);
    }
}
