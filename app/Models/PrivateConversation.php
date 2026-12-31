<?php

namespace App\Models;

use App\Enums\Feature;
use App\Models\Concerns\HasConversation;
use App\Support\Impersonation;
use DomainException;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

/**
 * Two members writing to each other. Nobody else can read it, organizers
 * included: they see only a message that one of the two reports.
 */
#[Fillable(['first_user_id', 'second_user_id', 'started_by'])]
class PrivateConversation extends Model
{
    use HasConversation;

    /** How many people someone can write to for the first time in a day. */
    private const NEW_PER_DAY = 10;

    /** The same for someone no organizer has met or approved yet. */
    private const NEW_PER_DAY_AS_NEWCOMER = 2;

    /**
     * @return BelongsTo<User, $this>
     */
    public function firstUser(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function secondUser(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function including(Builder $query, User $user): void
    {
        $query->where(fn (Builder $query) => $query->where('first_user_id', $user->getKey())->orWhere('second_user_id', $user->getKey()));
    }

    /**
     * With the last message this person can see, newest first. Leaves out those nobody wrote in.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function withLatestMessageFor(Builder $query, User $user): void
    {
        $query->whereHas('conversation.comments')
            ->with(['firstUser.media', 'secondUser.media', 'conversation.comments' => fn ($query) => $query->shownTo($user)->latest('id')->limit(1)])
            ->orderByDesc(Comment::query()->selectRaw('max(comments.id)')
                ->join('conversations', 'conversations.id', '=', 'comments.conversation_id')
                ->where('conversations.subject_type', (new self)->getMorphClass())
                ->whereColumn('conversations.subject_id', 'private_conversations.id'));
    }

    /**
     * What others wrote to this person since they last looked.
     *
     * @return Builder<Comment>
     */
    public static function unreadMessages(User $user): Builder
    {
        return Comment::query()
            ->shownTo($user)
            // Also from people whose account is gone.
            ->where(fn (Builder $query) => $query->where('comments.user_id', '!=', $user->getKey())->orWhereNull('comments.user_id'))
            ->whereIn('comments.conversation_id', Conversation::query()->select('id')
                ->where('subject_type', (new self)->getMorphClass())
                ->whereIn('subject_id', self::query()->including($user)->select('id')))
            ->whereNotExists(fn ($query) => $query->from('conversation_user')
                ->whereColumn('conversation_user.conversation_id', 'comments.conversation_id')
                ->where('conversation_user.user_id', $user->getKey())
                ->whereColumn('conversation_user.last_read_comment_id', '>=', 'comments.id'));
    }

    public static function between(User $one, User $other): ?self
    {
        return static::query()->where(self::pair($one, $other))->first();
    }

    /**
     * Write to someone, usually for the first time.
     *
     * @throws DomainException when they cannot
     */
    public static function start(User $from, User $to, string $body): self
    {
        if ($existing = self::between($from, $to)) {
            Conversation::about($existing)->post($from, $body);

            return $existing;
        }

        if (! $to->takesMessagesFrom($from)) {
            throw new DomainException("{$to->name} is not taking messages.");
        }

        return DB::transaction(function () use ($from, $to, $body): self {
            // Locked, so sending many at once cannot get around the limit.
            User::query()->lockForUpdate()->findOrFail($from->getKey());
            $limit = $from->isTrusted() ? self::NEW_PER_DAY : self::NEW_PER_DAY_AS_NEWCOMER;

            if (static::query()->where('started_by', $from->getKey())->where('created_at', '>', now()->subDay())->count() >= $limit) {
                throw new DomainException('You wrote to several new people today. Please wait until tomorrow to write to another.');
            }

            $private = static::query()->createOrFirst(self::pair($from, $to), ['started_by' => $from->getKey()]);
            Conversation::about($private)->post($from, $body);

            return $private;
        });
    }

    public function isBetween(User $user): bool
    {
        return in_array($user->getKey(), [$this->first_user_id, $this->second_user_id], true);
    }

    /** The other person, or null once their account is gone. */
    public function otherThan(User $user): ?User
    {
        return $this->first_user_id === $user->getKey() ? $this->secondUser : $this->firstUser;
    }

    public function conversationTitle(): string
    {
        return 'your private conversation';
    }

    public function conversationUrl(): string
    {
        return route('messages.show', $this);
    }

    /** An admin using the site as one of them does not get to read it. */
    public function conversationOpenTo(User $user): bool
    {
        return Feature::Messages->enabled() && $this->isBetween($user) && $user->hasVerifiedEmail() && ! Impersonation::isActive();
    }

    public function conversationTakesWritingFrom(User $user): bool
    {
        $other = $this->otherThan($user);

        return $user->canTakePart() && $other !== null && ! $other->isSuspended() && ! $user->isBlockedWith($other);
    }

    public function conversationManagedBy(User $user): bool
    {
        return false;
    }

    public function conversationIsPrivate(): bool
    {
        return true;
    }

    /**
     * @return array<int, int>
     */
    public function conversationFollowerIds(): array
    {
        return array_values(array_filter([$this->first_user_id, $this->second_user_id]));
    }

    /**
     * @return array{first_user_id: int, second_user_id: int}
     */
    private static function pair(User $one, User $other): array
    {
        [$first, $second] = collect([$one->getKey(), $other->getKey()])->sort()->values()->all();

        return ['first_user_id' => $first, 'second_user_id' => $second];
    }
}
