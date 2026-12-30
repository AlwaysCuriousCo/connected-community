<?php

namespace App\Console\Commands;

use App\Enums\Role;
use App\Models\Announcement;
use App\Models\Event;
use App\Models\LibraryItem;
use App\Models\Registration;
use App\Models\User;
use App\States\Registration\Attended;
use App\States\Registration\Cancelled;
use App\States\Registration\Confirmed;
use App\States\Registration\Waitlisted;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Storyfeed\Facades\Storyfeed;
use Storyfeed\Models\Activity;
use Storyfeed\PendingActivity;

/**
 * Tells the stories from before the feed existed, dated as closely as the
 * records allow. They keep only their latest state, so a story is told only
 * where the record still proves it, and never names who acted as staff. Anything the feed
 * already covers is skipped, so this is safe to run again.
 */
class BackfillCommunityActivity extends Command
{
    protected $signature = 'community:backfill-activity';

    protected $description = 'Add past events, news, registrations, resources and members to the community activity feed';

    public function handle(): int
    {
        // Oldest first, because grouping looks back at what came before.
        $stories = collect()
            ->concat($this->members())
            ->concat($this->content())
            ->concat($this->registrations())
            ->concat($this->resources())
            ->sortBy(fn (array $story): Carbon => $story['at'])
            ->each(fn (array $story) => $story['story']->publishedAt($story['at'])->publish());

        $this->info("Added {$stories->count()} past stories.");

        return self::SUCCESS;
    }

    /**
     * @return Collection<int, array{at: Carbon, story: PendingActivity}>
     */
    private function members(): Collection
    {
        return User::query()->whereNotNull('email_verified_at')->get()->toBase()
            ->reject(fn (User $member): bool => $this->isTold(['join'], fn (Builder $query) => $query->actor($member)))
            ->map(fn (User $member): array => [
                'at' => $member->email_verified_at,
                'story' => Storyfeed::activity('join')->by($member),
            ]);
    }

    /**
     * @return Collection<int, array{at: Carbon, story: PendingActivity}>
     */
    private function content(): Collection
    {
        return collect()
            ->concat(Event::query()->whereNotNull('published_at')->get())
            ->concat(Announcement::query()->with('author')->whereNotNull('published_at')->get())
            ->reject(fn (Event|Announcement $content): bool => $this->isTold(['publish', 'schedule'], fn (Builder $query) => $query->object($content)))
            ->map(function (Event|Announcement $content): array {
                $isScheduled = $content->published_at->isFuture();

                return [
                    // A publish date can be typed in, but nothing was news before it was written.
                    'at' => $isScheduled ? $content->created_at : $content->published_at->max($content->created_at),
                    'story' => $this->by($content instanceof Announcement ? $content->author : null)
                        ->action($isScheduled ? 'schedule' : 'publish', $content),
                ];
            });
    }

    /**
     * @return Collection<int, array{at: Carbon, story: PendingActivity}>
     */
    private function registrations(): Collection
    {
        return Registration::query()->with(['user', 'event'])
            ->whereState('state', [Confirmed::class, Attended::class, Waitlisted::class, Cancelled::class])
            ->get()->toBase()
            ->reject(fn (Registration $registration): bool => $this->isTold(
                ['register', 'waitlist', 'cancel', 'promote'],
                fn (Builder $query) => $query
                    ->where(fn (Builder $query) => $query->actor($registration->user)->object($registration->event))
                    ->orWhere(fn (Builder $query) => $query->object($registration->user)->target($registration->event)),
            ))
            ->map(function (Registration $registration): array {
                $verb = match ($registration->state::class) {
                    Waitlisted::class => 'waitlist',
                    Cancelled::class => 'cancel',
                    default => 'register',
                };

                return [
                    'at' => $verb === 'cancel' ? $registration->updated_at : $registration->created_at,
                    'story' => $this->by($registration->user)->action($verb, $registration->event),
                ];
            });
    }

    /**
     * @return Collection<int, array{at: Carbon, story: PendingActivity}>
     */
    private function resources(): Collection
    {
        $resources = LibraryItem::query()->with('submitter.roles')->get()->toBase();

        $submitted = $resources
            // Staff add resources already approved, which was never a submission.
            // Taking one out of the library clears that date, so ask who it was too.
            ->reject(fn (LibraryItem $resource): bool => $resource->submitter?->hasAnyRole(Role::panels()['community'])
                || ($resource->isApproved() && $resource->approved_at->lte($resource->created_at)))
            ->reject(fn (LibraryItem $resource): bool => $this->isTold(['submit'], fn (Builder $query) => $query->object($resource)))
            ->map(fn (LibraryItem $resource): array => [
                'at' => $resource->created_at,
                'story' => $this->by($resource->submitter)->action('submit', $resource),
            ]);

        $approved = $resources
            ->filter(fn (LibraryItem $resource): bool => $resource->isApproved())
            ->reject(fn (LibraryItem $resource): bool => $this->isTold(['approve'], fn (Builder $query) => $query->object($resource)))
            ->map(fn (LibraryItem $resource): array => [
                'at' => $resource->approved_at,
                'story' => $this->by(null)->action('approve', $resource),
            ]);

        return $submitted->concat($approved);
    }

    private function by(?Model $actor): PendingActivity
    {
        return $actor ? Storyfeed::activity()->by($actor) : Storyfeed::activity()->anonymously();
    }

    /**
     * Whether the feed has this story, counting any that were removed from it.
     *
     * @param  list<string>  $verbs
     * @param  callable(Builder<Activity>): mixed  $about
     */
    private function isTold(array $verbs, callable $about): bool
    {
        return Activity::query()->withTrashed()
            ->whereIn('verb', $verbs)
            ->where(fn (Builder $query) => $about($query))
            ->exists();
    }
}
