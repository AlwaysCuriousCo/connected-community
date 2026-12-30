<?php

namespace App\Support;

use App\Enums\Feature;
use App\Models\Announcement;
use App\Models\Comment;
use App\Models\Conversation;
use App\Models\Event;
use App\Models\HelpSlot;
use App\Models\Post;
use App\Models\PrivateConversation;
use App\Models\User;
use App\States\Registration\Confirmed;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * What a member finds on the home page: what is going on, and where they
 * could join in. Only things they may see.
 */
final readonly class MemberHome
{
    public function __construct(private User $user) {}

    /** The next one they signed up for, or else simply the next one. */
    public function nextEvent(): ?Event
    {
        $upcoming = fn (): Builder => Event::query()->published()->upcoming()->whereNull('cancelled_at')->with(['location', 'media', 'terms']);

        return $upcoming()->whereHas('registrations', fn (Builder $query) => $query->whereBelongsTo($this->user)->whereState('state', Confirmed::class))->first()
            ?? $upcoming()->first();
    }

    /**
     * Jobs at coming events that nobody took on yet.
     *
     * @return Collection<int, HelpSlot>
     */
    public function handsNeeded(): Collection
    {
        return HelpSlot::openFor($this->user)->limit(3)->get()->toBase();
    }

    /** @return Collection<int, Announcement> */
    public function news(): Collection
    {
        return Announcement::query()->published()->visibleTo($this->user)->latest('published_at')->limit(3)->get()->toBase();
    }

    /** @return Collection<int, Post> */
    public function questions(): Collection
    {
        return $this->hasPosts() ? $this->posts()->couldBeAnsweredBy($this->user)->latest('id')->limit(3)->get()->toBase() : collect();
    }

    /** @return Collection<int, Post> */
    public function recentPosts(): Collection
    {
        return $this->hasPosts() ? $this->posts()->whereRelation('type', 'is_question', false)->latest('id')->limit(4)->get()->toBase() : collect();
    }

    /**
     * The last thing said in each of the conversations that moved most recently.
     *
     * @return Collection<int, Comment>
     */
    public function conversations(): Collection
    {
        if (! Feature::Conversations->enabled()) {
            return collect();
        }

        return Conversation::query()
            ->where('subject_type', '!=', (new PrivateConversation)->getMorphClass())
            ->whereHas('comments', fn (Builder $query) => $query->shownTo($this->user))
            ->with(['subject', 'comments' => fn ($query) => $query->shownTo($this->user)->with('author.media')->latest('id')->limit(1)])
            ->orderByDesc(Comment::query()->selectRaw('max(id)')->whereColumn('conversation_id', 'conversations.id'))
            // More than are shown, because some may be closed to this person.
            ->limit(20)
            ->get()
            ->filter(fn (Conversation $conversation): bool => $conversation->isOpenTo($this->user))
            ->take(4)
            ->map(fn (Conversation $conversation): Comment => $conversation->comments->first()->setRelation('conversation', $conversation))
            ->values()
            ->toBase();
    }

    private function hasPosts(): bool
    {
        return Feature::Posts->enabled();
    }

    /** @return Builder<Post> */
    private function posts(): Builder
    {
        return Post::query()->shownTo($this->user)->ordinary()->forCards($this->user);
    }
}
