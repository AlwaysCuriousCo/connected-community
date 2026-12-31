<?php

namespace App\Models;

use App\Enums\Feature;
use App\Enums\ReactionKind;
use App\Enums\Role;
use App\Models\Concerns\AsksWhoKnows;
use App\Models\Concerns\HasConversation;
use App\Models\Concerns\HasPhotos;
use App\Models\Concerns\HasPoll;
use App\Models\Concerns\HasReactions;
use App\Models\Concerns\HasTerms;
use App\Models\Concerns\Moderated;
use App\Notifications\QuestionAsked;
use App\Support\MemberText;
use Database\Factories\PostFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\HtmlString;
use Spatie\MediaLibrary\HasMedia;

/**
 * Something a member shows, tells or asks. Members only. Everything else
 * people say about it is in its conversation.
 */
#[Fillable(['title', 'body', 'post_type_id', 'is_public'])]
class Post extends Model implements HasMedia
{
    /** @use HasFactory<PostFactory> */
    use AsksWhoKnows, HasConversation, HasFactory, HasPhotos, HasPoll, HasReactions, HasTerms, Moderated;

    /** How long something is on the exchange board, unless its author picks another time. */
    public const DAYS_UP = 30;

    protected function casts(): array
    {
        return ['is_public' => 'boolean', 'solved_at' => 'datetime', 'hidden_at' => 'datetime', 'edited_at' => 'datetime', 'asked_again_at' => 'datetime', 'expires_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        // Its time on the exchange board stands still while nobody can see it.
        static::updating(function (self $post): void {
            $hiddenAt = $post->getOriginal('hidden_at');

            if ($hiddenAt && $post->hidden_at === null && $post->expires_at) {
                $post->expires_at = now()->add($hiddenAt->diff($post->expires_at));
            }
        });
    }

    /**
     * @return BelongsTo<PostType, $this>
     */
    public function type(): BelongsTo
    {
        return $this->belongsTo(PostType::class, 'post_type_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function isBy(User $user): bool
    {
        return $this->user_id === $user->getKey();
    }

    public function isOpenTo(User $user): bool
    {
        return (! $this->type->is_exchange ? Feature::Posts : Feature::Exchange)->enabled() && $user->canTakePart() && $this->isShownTo($user);
    }

    /** Whether visitors can read it too: its author chose that, and nobody hid it. */
    public function isOpenToEveryone(): bool
    {
        return static::query()->openToEveryone()->whereKey($this)->exists();
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function openToEveryone(Builder $query): void
    {
        if (! Feature::LivingHome->enabled() || ! Feature::Posts->enabled()) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->ordinary()->where('is_public', true)->whereNull('hidden_at')
            ->whereDoesntHave('author', fn (Builder $query) => $query->whereNotNull('suspended_at'));
    }

    /**
     * All but those on the exchange board, which has a page of its own.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function ordinary(Builder $query): void
    {
        $query->whereRelation('type', 'is_exchange', false);
    }

    /**
     * On the exchange board now. See isAvailable().
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function available(Builder $query): void
    {
        $query->whereRelation('type', 'is_exchange', true)->whereNull('solved_at')->where('expires_at', '>', now());
    }

    /**
     * Left the exchange board by itself, not because it was taken.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function ended(Builder $query): void
    {
        $query->whereRelation('type', 'is_exchange', true)->whereNull('solved_at')->where('expires_at', '<=', now());
    }

    public function isAvailable(): bool
    {
        return $this->type->is_exchange && $this->solved_at === null && $this->expires_at?->isFuture();
    }

    /** Mark something on the exchange board as taken, or put it up again. */
    public function canBeTakenDownBy(User $user): bool
    {
        return $this->type->is_exchange && ($this->isBy($user) || $this->moderatedBy($user));
    }

    /** On the exchange board from now, whether it was taken or its time was over. */
    public function putUp(int $days = self::DAYS_UP): void
    {
        $this->forceFill(['solved_at' => null, 'expires_at' => now()->addDays($days)])->save();
    }

    /**
     * Open questions from others this month. Those about something this person knows come first.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function couldBeAnsweredBy(Builder $query, User $user): void
    {
        $query->whereRelation('type', 'is_question', true)
            ->whereNull('solved_at')
            ->where('user_id', '!=', $user->getKey())
            ->where('created_at', '>', now()->subMonth())
            ->withCount(['terms as known_count' => fn (Builder $query) => $query->whereKey($user->terms->modelKeys())])
            ->orderByDesc('known_count');
    }

    /**
     * What <x-post-card> shows, with the comments this person can see counted.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function forCards(Builder $query, ?User $user, bool $manages = false): void
    {
        $query->with([
            'type', 'author.media', 'media', 'terms',
            'conversation' => fn ($query) => $query->withCount(['comments' => fn ($query) => $user ? $query->shownTo($user, $manages) : $query->whereNull('hidden_at')]),
        ]);
    }

    public function canBeSolvedBy(User $user): bool
    {
        return $this->type->is_question && ($this->isBy($user) || $this->moderatedBy($user));
    }

    /** With the comment that did it, or because they found out some other way. */
    public function solve(?Comment $answer = null): void
    {
        $this->forceFill(['solved_at' => $this->solved_at ?? now(), 'answer_id' => $answer?->getKey()])->save();
    }

    public function reopen(): void
    {
        $this->forceFill(['solved_at' => null, 'answer_id' => null])->save();
    }

    public function url(): string
    {
        return route('posts.show', $this);
    }

    public function html(): HtmlString
    {
        return MemberText::html($this->body);
    }

    public function conversationTitle(): string
    {
        return $this->title;
    }

    public function conversationUrl(): string
    {
        return $this->url();
    }

    public function conversationOpenTo(User $user): bool
    {
        return $this->isOpenTo($user);
    }

    /** @return array<int, int> */
    public function conversationFollowerIds(): array
    {
        return array_filter([$this->user_id]);
    }

    /**
     * Praise does not fit a question, but wanting an evening about it does. Neither fits something for sale.
     *
     * @return array<int, ReactionKind>
     */
    public function reactionKinds(): array
    {
        return match (true) {
            $this->type->is_exchange => [],
            $this->type->is_question => [ReactionKind::WouldCome],
            default => ReactionKind::cases(),
        };
    }

    public function moderationExcerpt(): string
    {
        return "{$this->title}\n{$this->body}";
    }

    public function moderatedBy(User $user): bool
    {
        return $user->managesCommunity();
    }

    protected function isStillToAnnounce(): bool
    {
        return $this->type->is_question && $this->asked_at === null;
    }

    /** A question should not wait for somebody to come across it. */
    public function announce(): void
    {
        if ($this->type->is_question) {
            $this->forceFill(['asked_at' => now()])->save();
            User::query()->reachable()->withRole(Role::panels()['community'])
                ->whereKeyNot($this->user_id)
                ->eachById(fn (User $user) => $user->notify(new QuestionAsked($this)));
            $this->askWhoKnows();
        }
    }
}
