<?php

namespace App\Models;

use App\Enums\Feature;
use App\Enums\Role;
use App\Notifications\CommentPosted;
use DomainException;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

/**
 * What people say about one record. It has no privacy of its own: whoever
 * the record is open to can read it and join in.
 */
#[Fillable(['subject_type', 'subject_id'])]
class Conversation extends Model
{
    private const PER_TEN_MINUTES = 15;

    protected function casts(): array
    {
        return ['locked_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        // One by one, so their photos are deleted too.
        static::deleting(function (self $conversation): void {
            $conversation->comments()->eachById(fn (Comment $comment) => $comment->delete());
        });
    }

    /** The conversation about a record, made now if nobody has written yet. */
    public static function about(Model $subject): self
    {
        return static::query()->createOrFirst([
            'subject_type' => $subject->getMorphClass(),
            'subject_id' => $subject->getKey(),
        ])->setRelation('subject', $subject);
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return HasMany<Comment, $this>
     */
    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class);
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function participants(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withPivot('muted_at', 'last_read_comment_id');
    }

    public function isLocked(): bool
    {
        return $this->locked_at !== null;
    }

    public function isOpenTo(User $user): bool
    {
        return Feature::Conversations->enabled()
            && ! $user->isSuspended()
            && (bool) $this->subject?->conversationOpenTo($user);
    }

    /**
     * Add a comment, follow the conversation, and tell the people in it.
     *
     * @param  array<int, int>  $mentions  ids of people picked with @
     * @param  array<int, string>  $photos  paths of image files
     * @param  string|null  $inboundId  the email it came from
     *
     * @throws DomainException when this person cannot write here
     */
    public function post(User $author, string $body, array $mentions = [], array $photos = [], ?string $inboundId = null): Comment
    {
        if (! $this->isOpenTo($author)) {
            throw new DomainException('You cannot take part in this conversation.');
        }

        if (! $this->subject->conversationTakesWritingFrom($author)) {
            throw new DomainException($this->subject->conversationIsPrivate() ? 'You cannot write to this person.' : 'Join first to write here.');
        }

        if ($this->isLocked() && ! $this->subject->conversationManagedBy($author)) {
            throw new DomainException('This conversation is closed.');
        }

        $limit = "comment:{$author->getKey()}";

        if (RateLimiter::tooManyAttempts($limit, self::PER_TEN_MINUTES)) {
            throw new DomainException('That is a lot at once. Please wait a few minutes.');
        }

        RateLimiter::hit($limit, 600);

        return DB::transaction(function () use ($author, $body, $mentions, $photos, $inboundId): Comment {
            $comment = new Comment(['body' => trim($body)]);
            $comment->inbound_id = $inboundId;
            $comment->conversation()->associate($this);
            $comment->author()->associate($author);
            $mentioned = $this->mentionable($author)->whereKey(array_slice($mentions, 0, 10))->whereKeyNot($author)->get()
                ->filter(fn (User $user): bool => $comment->names($user) && $this->isOpenTo($user));
            $comment->mentions = $mentioned->map(fn (User $user): array => ['id' => $user->getKey(), 'name' => $user->name])->values()->all();
            $comment->save();

            foreach ($photos as $photo) {
                $comment->addPhoto($photo);
            }

            $this->follow($author);

            if ($this->subject->conversationIsPrivate()) {
                // Whoever answers, by email too, has read what came before.
                $this->markReadBy($author);
                $comment->announce();
            } else {
                $comment->publishOrHold();
            }

            return $comment;
        });
    }

    public function follow(User $user): void
    {
        $this->participants()->syncWithoutDetaching([$user->getKey() => ['muted_at' => null]]);
    }

    public function mute(User $user): void
    {
        $this->participants()->syncWithoutDetaching([$user->getKey() => ['muted_at' => now()]]);
    }

    /** Everything in it so far. Only counted for private conversations. */
    public function markReadBy(User $user): void
    {
        // Two open tabs can do this at the same moment.
        DB::table('conversation_user')->upsert(
            [['conversation_id' => $this->getKey(), 'user_id' => $user->getKey(), 'last_read_comment_id' => $this->comments()->max('id')]],
            ['conversation_id', 'user_id'],
            ['last_read_comment_id'],
        );
    }

    public function isFollowedBy(User $user): bool
    {
        return $this->followers()->whereKey($user)->exists();
    }

    /**
     * Everyone who joined in or belongs to the record, except who asked not to hear about it.
     *
     * @return Builder<User>
     */
    public function followers(): Builder
    {
        $rows = fn () => DB::table('conversation_user')->where('conversation_id', $this->getKey())->select('user_id');

        return User::query()
            ->where(fn (Builder $query) => $query
                ->whereIn('id', $rows())
                ->orWhereIn('id', $this->subject->conversationFollowerIds()))
            ->whereNotIn('id', $rows()->whereNotNull('muted_at'));
    }

    /**
     * People who can be named with @: those who wrote here, and members who
     * chose to be listed. Nobody finds out this way that an unlisted person is around,
     * and a guest with a seat cannot look up the directory.
     *
     * @return Builder<User>
     */
    public function mentionable(User $by): Builder
    {
        return User::query()->reachable()->where(fn (Builder $query) => $query
            ->whereIn('id', $this->comments()->whereNull('hidden_at')->select('user_id'))
            ->when(Feature::Directory->enabled() && $by->canTakePart() && ! $this->subject->conversationIsPrivate(), fn (Builder $query) => $query->orWhere(fn (Builder $query) => $query->inDirectory())));
    }

    /** Notify people about a comment they can now read. */
    public function tell(Comment $comment): void
    {
        $mentioned = User::query()->reachable()->findMany(array_column($comment->mentions ?? [], 'id'));
        $mentioned->each(fn (User $user) => $user->notify(new CommentPosted($comment, isMention: true)));

        $this->followers()->reachable()
            ->whereKeyNot([$comment->user_id, ...$mentioned->modelKeys()])
            ->eachById(fn (User $user) => $user->notify(new CommentPosted($comment)));

        // Somebody asking the first question should not wait for a stranger to notice.
        if (! $this->subject->conversationIsPrivate() && $this->comments()->where('id', '<', $comment->getKey())->doesntExist()) {
            User::query()->reachable()->withRole(Role::panels()['community'])
                ->whereKeyNot([$comment->user_id, ...$mentioned->modelKeys(), ...$this->followers()->pluck('id')])
                ->whereNotIn('id', DB::table('conversation_user')->where('conversation_id', $this->getKey())->whereNotNull('muted_at')->select('user_id'))
                ->eachById(fn (User $user) => $user->notify(new CommentPosted($comment)));
        }
    }
}
