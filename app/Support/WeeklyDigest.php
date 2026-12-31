<?php

namespace App\Support;

use App\Enums\CaseReason;
use App\Enums\Delivery;
use App\Enums\Feature;
use App\Enums\NotificationTopic;
use App\Filament\Member\Resources\Directory\DirectoryResource;
use App\Models\Announcement;
use App\Models\Event;
use App\Models\HelpSlot;
use App\Models\Post;
use App\Models\Setting;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * What one person gets in their weekly summary: only things they may see,
 * and nothing at all when the week was quiet. To add a section, add a method
 * that returns rows and name it in sections().
 */
final readonly class WeeklyDigest
{
    private const DAY_SETTING = 'digest.day';

    private const PER_SECTION = 5;

    /** @param  CarbonInterface  $since  Their last summary, or a week ago. */
    public function __construct(private User $user, private CarbonInterface $since) {}

    /** The day it goes out, 0 for Sunday. */
    public static function day(): int
    {
        return (int) Setting::get(self::DAY_SETTING, CarbonInterface::THURSDAY);
    }

    public static function sendOn(int $day): void
    {
        Setting::set(self::DAY_SETTING, $day);
    }

    /**
     * Only the sections with something in them.
     *
     * @return array<string, Collection<int, array{title: string, url: string, detail: string}>>
     */
    public function sections(): array
    {
        return array_filter([
            'For you' => $this->activity(),
            'News' => $this->news(),
            'Coming up' => $this->events(),
            'Hands needed' => $this->handsNeeded(),
            'Can you help?' => $this->questions(),
            'New from members' => $this->posts(),
            'On the exchange board' => $this->exchange(),
            'Say hello to' => $this->newMembers(),
        ], fn (Collection $rows): bool => $rows->isNotEmpty());
    }

    /** What they asked to hear about weekly and have not read under the bell. */
    private function activity(): Collection
    {
        $topics = array_filter(NotificationTopic::availableTo($this->user), fn (NotificationTopic $topic): bool => $topic !== NotificationTopic::WeeklySummary
            && $this->user->deliveryFor($topic) === Delivery::Weekly);

        return $this->user->unreadNotifications()
            ->where('created_at', '>', $this->since)
            ->whereIn('data->topic', array_column($topics, 'value'))
            ->limit(10)
            ->get()
            ->map(fn (DatabaseNotification $notification): array => $this->row(
                // Kept escaped for the bell.
                htmlspecialchars_decode((string) $notification->data['title'], ENT_QUOTES),
                route('notifications.open', $notification->id),
            ))
            ->toBase();
    }

    /** News nobody was emailed about when it came out. */
    private function news(): Collection
    {
        return Announcement::query()->published()->visibleTo($this->user)
            ->where('published_at', '>', $this->since)
            ->whereNull('emailed_at')
            ->where('email_members', false)
            ->latest('published_at')
            ->limit(self::PER_SECTION)
            ->get()
            ->map(fn (Announcement $news): array => $this->row($news->title, route('news.show', $news), $news->summary))
            ->toBase();
    }

    private function events(): Collection
    {
        return Event::query()->published()->upcoming()
            ->whereNull('cancelled_at')
            ->where('starts_at', '<', now()->addWeeks(2))
            ->limit(self::PER_SECTION)
            ->get()
            ->map(function (Event $event): array {
                $going = Attendees::shownTo($this->user, $event) ? Attendees::of($event)->going : 0;

                return $this->row($event->title, route('events.show', $event), implode(', ', array_filter([
                    ($times = EventTimes::for($event, $this->user))->short(),
                    ($community = $times->communityStart()) ? "community time {$community}" : null,
                    $going ? "{$going} going" : null,
                ])));
            })
            ->toBase();
    }

    private function handsNeeded(): Collection
    {
        return HelpSlot::openFor($this->user)->limit(self::PER_SECTION)->get()
            ->map(fn (HelpSlot $slot): array => $this->row($slot->title, $slot->url(), $slot->event->title.', '.EventTimes::for($slot->event, $this->user)->short()))
            ->toBase();
    }

    /** Those about something they know come first. */
    private function questions(): Collection
    {
        return $this->readablePosts(fn (Builder $query) => $query->couldBeAnsweredBy($this->user));
    }

    private function posts(): Collection
    {
        return $this->readablePosts(fn (Builder $query) => $this->newFromOthers($query->ordinary()->whereRelation('type', 'is_question', false)));
    }

    private function exchange(): Collection
    {
        return Feature::Exchange->enabled() ? $this->readablePosts(fn (Builder $query) => $this->newFromOthers($query->available())) : collect();
    }

    /**
     * @param  Builder<Post>  $query
     * @return Builder<Post>
     */
    private function newFromOthers(Builder $query): Builder
    {
        return $query
            ->where('user_id', '!=', $this->user->getKey())
            ->where(fn (Builder $query) => $query
                ->where('created_at', '>', $this->since)
                // Members only saw a held post once it was approved.
                ->orWhereHas('cases', fn (Builder $query) => $query->where('reason', CaseReason::FirstPost)->where('resolved_at', '>', $this->since)));
    }

    /** Listed people only, who chose to be found. */
    private function newMembers(): Collection
    {
        if (! Feature::Directory->enabled() || ! $this->user->canTakePart()) {
            return collect();
        }

        return User::query()->inDirectory()->members()
            ->where('email_verified_at', '>', $this->since)
            ->whereKeyNot($this->user)
            ->latest('email_verified_at')
            ->limit(self::PER_SECTION)
            ->get()
            ->map(fn (User $member): array => $this->row($member->name, DirectoryResource::getUrl(panel: 'member'), $member->location))
            ->toBase();
    }

    private function readablePosts(callable $filter): Collection
    {
        if (! Feature::Posts->enabled() || ! $this->user->canTakePart()) {
            return collect();
        }

        return Post::query()->shownTo($this->user)->tap($filter)
            ->with(['author', 'type'])
            ->latest('id')
            ->limit(self::PER_SECTION)
            ->get()
            ->map(fn (Post $post): array => $this->row($post->title, $post->url(), ($post->type->is_exchange ? "{$post->type->name}, " : '').'from '.($post->author->name ?? 'a former member')))
            ->toBase();
    }

    /**
     * @return array{title: string, url: string, detail: string}
     */
    private function row(string $title, string $url, ?string $detail = null): array
    {
        return ['title' => $title, 'url' => $url, 'detail' => Str::limit((string) $detail, 140)];
    }
}
