<?php

namespace App\Support;

use App\Enums\Feature;
use App\Enums\ReactionKind;
use App\Filament\Community\Resources\Events\EventResource;
use App\Filament\Community\Resources\Members\MemberResource;
use App\Models\Comment;
use App\Models\Event;
use App\Models\HelpSlot;
use App\Models\Post;
use App\Models\PrivateConversation;
use App\Models\Reaction;
use App\Models\Registration;
use App\Models\User;
use App\States\Registration\Attended;
use App\States\Registration\Cancelled;
use App\States\Registration\Confirmed;
use App\States\Registration\Maybe;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Where a community manager can make a difference today: people and events
 * that need somebody, not numbers. To add a section, add a method that
 * returns rows and name it in sections().
 *
 * @phpstan-type Row array{title: string, url: string, detail: string}
 */
final class CommunityHealth
{
    private const PER_SECTION = 5;

    /** Somebody who came this often in a year is a regular. */
    private const REGULAR = 3;

    private const QUIET_DAYS = 90;

    /**
     * Only the sections with something in them.
     *
     * @return array<string, array{advice: string, rows: Collection<int, Row>}>
     */
    public function sections(): array
    {
        return array_filter([
            'Questions without a reply' => ['advice' => 'Answer, or ask somebody who knows.', 'rows' => $this->unansweredQuestions()],
            'New members nobody greeted' => ['advice' => 'A short hello makes it likely they come back.', 'rows' => $this->ungreetedMembers()],
            'Events with few sign-ups' => ['advice' => 'Tell people about it, or ask a few in person.', 'rows' => $this->quietEvents()],
            'Jobs nobody took on' => ['advice' => 'Ask somebody who did it before.', 'rows' => $this->openJobs()],
            'Regulars who have gone quiet' => ['advice' => 'Ask how they are.', 'rows' => $this->quietRegulars()],
            'Say thank you' => ['advice' => 'Others found what they wrote this month helpful.', 'rows' => $this->mostHelpful()],
        ], fn (array $section): bool => $section['rows']->isNotEmpty());
    }

    /** @return Collection<int, Row> */
    private function unansweredQuestions(): Collection
    {
        if (! Feature::Posts->enabled()) {
            return collect();
        }

        return Post::query()
            ->whereRelation('type', 'is_question', true)
            ->shownToEveryone()
            ->whereNull('solved_at')
            ->whereBetween('created_at', [now()->subMonths(2), now()->subDay()])
            // What its author adds is not a reply.
            ->whereDoesntHave('conversation.comments', fn (Builder $query) => $query->shownToEveryone()
                ->where(fn (Builder $query) => $query->whereNull('comments.user_id')->orWhereColumn('comments.user_id', '!=', 'posts.user_id')))
            ->oldest()
            ->limit(self::PER_SECTION)
            ->get()
            ->map(fn (Post $post): array => $this->row($post->title, $post->url(), 'Asked '.$post->created_at->diffForHumans()))
            ->toBase();
    }

    /**
     * Joined a few days ago or more, and nobody wrote to them or answered
     * anything they wrote. Of private messages it asks only who wrote, never
     * what, and words that are hidden or from someone suspended greet nobody.
     *
     * @return Collection<int, Row>
     */
    private function ungreetedMembers(): Collection
    {
        if (! Feature::Conversations->enabled()) {
            return collect();
        }

        $suspended = fn (): Builder => User::query()->whereNotNull('suspended_at')->select('id');
        $writtenTo = fn (string $member): Builder => PrivateConversation::query()
            ->whereNotNull($member)
            ->whereHas('conversation.comments', fn (Builder $query) => $query->shownToEveryone()->whereColumn('comments.user_id', '!=', "private_conversations.{$member}"))
            ->select($member);

        $members = User::query()->reachable()
            ->whereBetween('email_verified_at', [now()->subMonth(), now()->subDays(2)])
            ->whereDoesntHave('roles')
            ->whereNotIn('id', $writtenTo('first_user_id'))
            ->whereNotIn('id', $writtenTo('second_user_id'))
            ->whereNotIn('id', Post::query()->whereNotNull('user_id')
                ->whereHas('conversation.comments', fn (Builder $query) => $query->shownToEveryone()->whereColumn('comments.user_id', '!=', 'posts.user_id'))
                ->select('user_id'))
            // Somebody wrote after them in the same conversation.
            ->whereNotIn('id', Comment::query()->whereNotNull('user_id')
                ->whereExists(fn ($query) => $query->from('comments as later')
                    ->whereColumn('later.conversation_id', 'comments.conversation_id')
                    ->whereColumn('later.id', '>', 'comments.id')
                    ->whereColumn('later.user_id', '!=', 'comments.user_id')
                    ->whereNull('later.hidden_at')
                    ->whereNotIn('later.user_id', $suspended()))
                ->select('user_id'))
            ->oldest('email_verified_at')
            ->limit(self::PER_SECTION)
            ->get();
        $greeters = User::query()->findMany($members->pluck('greeter_id')->filter());

        return $members
            ->map(fn (User $member): array => $this->row(
                $member->name,
                MemberResource::getUrl('view', ['record' => $member], panel: 'community'),
                'Joined '.$member->email_verified_at->diffForHumans().(($greeter = $greeters->find($member->greeter_id)) ? ", {$greeter->name} was asked to say hello" : ''),
            ))
            ->toBase();
    }

    /**
     * In the next two weeks, with fewer than three people or less than a quarter of the seats taken.
     *
     * @return Collection<int, Row>
     */
    private function quietEvents(): Collection
    {
        return Event::query()->published()->upcoming()
            ->whereNull('cancelled_at')
            ->where('starts_at', '<', now()->addWeeks(2))
            // Nobody has to say they come to a drop-in event.
            ->where('registration_open', true)
            ->withCount(['registrations as going_count' => fn (Builder $query) => $query->whereState('state', [Confirmed::class, Attended::class, Maybe::class])])
            ->get()
            ->filter(fn (Event $event): bool => $event->going_count < min($event->capacity ?? PHP_INT_MAX, max(3, ($event->capacity ?? 0) / 4)))
            ->take(self::PER_SECTION)
            ->map(fn (Event $event): array => $this->row(
                $event->title,
                EventResource::getUrl('edit', ['record' => $event], panel: 'community'),
                $this->day($event->starts_at).', '.($event->capacity === null ? "{$event->going_count} going" : "{$event->going_count} of {$event->capacity} seats taken"),
            ))
            ->values()
            ->toBase();
    }

    /** @return Collection<int, Row> */
    private function openJobs(): Collection
    {
        if (! Feature::HelpWanted->enabled()) {
            return collect();
        }

        return HelpSlot::query()->open()
            ->whereHas('event', fn (Builder $query) => $query->published()
                ->whereNull('cancelled_at')
                ->whereBetween('starts_at', [now(), now()->addWeeks(2)]))
            ->with(['event', 'offers'])
            ->get()
            ->sortBy('event.starts_at')
            ->take(self::PER_SECTION)
            ->map(fn (HelpSlot $slot): array => $this->row(
                $slot->title,
                EventResource::getUrl('edit', ['record' => $slot->event], panel: 'community'),
                "{$slot->event->title}, {$this->day($slot->event->starts_at)}".($slot->needed > 1 ? ", {$slot->offers->count()} of {$slot->needed} found" : ''),
            ))
            ->values()
            ->toBase();
    }

    /**
     * Came often, for three months did not come, sign up or write, and has
     * no seat for what is ahead. Private messages are not looked at.
     *
     * @return Collection<int, Row>
     */
    private function quietRegulars(): Collection
    {
        $since = now()->subDays(self::QUIET_DAYS);
        $visits = fn (): Builder => Registration::query()->join('events', 'events.id', '=', 'registrations.event_id')->whereState('state', Attended::class);

        // If nobody marks who came any more, everyone would look quiet.
        if ($visits()->where('events.starts_at', '>', $since)->doesntExist()) {
            return collect();
        }

        $regulars = $visits()
            ->where('events.starts_at', '>', now()->subYear())
            ->groupBy('registrations.user_id')
            ->havingRaw('count(*) >= ? and max(events.starts_at) < ?', [self::REGULAR, $since->toDateTimeString()])
            ->selectRaw('registrations.user_id, count(*) as visits, max(events.starts_at) as last_visit')
            ->toBase()->get()->keyBy('user_id');

        return User::query()->reachable()
            ->whereKey($regulars->keys())
            ->whereDoesntHave('registrations', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->where('created_at', '>', $since)
                ->orWhere(fn (Builder $query) => $query
                    ->whereNotState('state', Cancelled::class)
                    ->whereHas('event', fn (Builder $query) => $query->whereNull('cancelled_at')->where('starts_at', '>', now())))))
            ->whereNotIn('id', $this->publicComments()->whereNotNull('user_id')->where('created_at', '>', $since)->select('user_id'))
            ->whereNotIn('id', Post::query()->whereNotNull('user_id')->where('created_at', '>', $since)->select('user_id'))
            ->get()
            // Those who came most are missed most.
            ->sortByDesc(fn (User $member): int => $regulars[$member->getKey()]->visits)
            ->take(self::PER_SECTION)
            ->map(fn (User $member): array => $this->row(
                $member->name,
                MemberResource::getUrl('view', ['record' => $member], panel: 'community'),
                "Came to {$regulars[$member->getKey()]->visits} events in a year, last on ".$this->day(Carbon::parse($regulars[$member->getKey()]->last_visit)),
            ))
            ->values()
            ->toBase();
    }

    /**
     * Not counting private messages, which are nobody else's business.
     *
     * @return Collection<int, Row>
     */
    private function mostHelpful(): Collection
    {
        if (! Feature::Reactions->enabled()) {
            return collect();
        }

        $thanks = Reaction::query()
            ->where('kind', ReactionKind::Helpful)
            ->where('created_at', '>', now()->subMonth())
            ->whereHasMorph('subject', [Post::class, Comment::class], function (Builder $query, string $type): void {
                $query->whereNull('hidden_at')->when($type === Comment::class, fn (Builder $query) => $query->whereIn('id', $this->publicComments()->select('id')));
            })
            ->with('subject')
            ->get()
            ->countBy(fn (Reaction $reaction): int => (int) $reaction->subject->user_id)
            ->sortDesc();

        return User::query()->reachable()->whereKey($thanks->keys())->get()
            ->sortByDesc(fn (User $member): int => $thanks[$member->getKey()])
            ->take(3)
            ->map(fn (User $member): array => $this->row(
                $member->name,
                MemberResource::getUrl('view', ['record' => $member], panel: 'community'),
                "\"Helpful\" {$thanks[$member->getKey()]} ".str('time')->plural($thanks[$member->getKey()]),
            ))
            ->values()
            ->toBase();
    }

    /**
     * Without private messages, which are nobody else's business.
     *
     * @return Builder<Comment>
     */
    private function publicComments(): Builder
    {
        return Comment::query()->whereRelation('conversation', 'subject_type', '!=', (new PrivateConversation)->getMorphClass());
    }

    /** Staff screens stay on the community's clock. */
    private function day(Carbon $date): string
    {
        return abs($date->diffInMonths()) < 6 ? $date->format('D, M j') : $date->format('M j, Y');
    }

    /**
     * @return Row
     */
    private function row(string $title, string $url, string $detail): array
    {
        return ['title' => $title, 'url' => $url, 'detail' => $detail];
    }
}
