<?php

namespace App\Models;

use App\Enums\AnnouncementType;
use App\Enums\Feature;
use App\Enums\NotificationTopic;
use App\Notifications\NewsPublished;
use App\Support\MemberFeed;
use App\Support\MemberLists;
use Database\Factories\AnnouncementFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Spatie\MediaLibrary\HasMedia;
use Storyfeed\Concerns\InteractsWithFeed;
use Storyfeed\Contracts\Feedable;
use Storyfeed\FeedContext;
use Storyfeed\FeedMedia;

#[Fillable(['title', 'slug', 'summary', 'body', 'type', 'is_public', 'published_at', 'author_id', 'email_members'])]
class Announcement extends Model implements Feedable, HasMedia
{
    /** @use HasFactory<AnnouncementFactory> */
    use Concerns\AnnouncesPublishing, Concerns\HasConversation, Concerns\HasCover, Concerns\HasPoll, HasFactory, InteractsWithFeed;

    protected function casts(): array
    {
        return [
            'type' => AnnouncementType::class,
            'is_public' => 'boolean',
            'published_at' => 'datetime',
            'email_members' => 'boolean',
            'emailed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    public function conversationTitle(): string
    {
        return $this->title;
    }

    public function conversationUrl(): string
    {
        return route('news.show', $this);
    }

    /** Answers to a message for certain people would show them who else got it. */
    public function hasOpenAudience(): bool
    {
        return $this->is_public || $this->lists->where('hidden', false)->isEmpty();
    }

    public function conversationOpenTo(User $user): bool
    {
        return $this->hasOpenAudience() && $user->canTakePart() && static::query()->published()->visibleTo($user)->whereKey($this)->exists();
    }

    /** Also on a message for certain people, who can answer without learning who else got it. */
    public function pollOpenTo(User $user): bool
    {
        return Feature::Polls->enabled() && $user->canTakePart() && static::query()->published()->visibleTo($user)->whereKey($this)->exists();
    }

    public function pollCanShowNames(): bool
    {
        return $this->hasOpenAudience();
    }

    /** @return array<int, int> */
    public function conversationFollowerIds(): array
    {
        return array_filter([$this->author_id]);
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /** Where the story feed links to. */
    public static function feedMedia(FeedContext $context): ?FeedMedia
    {
        return FeedMedia::make($context->feed() === MemberFeed::name()
            ? route('news.show', $context->routeKey())
            : route('filament.community.resources.announcements.edit', ['record' => $context->routeKey()]));
    }

    /**
     * @return HasMany<AnnouncementList, $this>
     */
    public function lists(): HasMany
    {
        return $this->hasMany(AnnouncementList::class);
    }

    /**
     * The lists it goes to and is hidden from, which wins for anyone in both.
     * Neither applies to public items.
     *
     * @param  list<string>  $to
     * @param  list<string>  $hidden
     */
    public function setLists(array $to, array $hidden): void
    {
        DB::transaction(function () use ($to, $hidden): void {
            $this->lists()->delete();

            if (! $this->is_public) {
                $this->lists()->createMany([
                    ...array_map(fn (string $list): array => ['list' => $list], array_values(array_unique($to))),
                    ...array_map(fn (string $list): array => ['list' => $list, 'hidden' => true], array_values(array_unique($hidden))),
                ]);
            }
        });

        $this->unsetRelation('lists');
    }

    /**
     * Everyone it is for whom we may write to.
     *
     * @return Builder<User>
     */
    public function audience(): Builder
    {
        return self::audienceOf(
            $this->is_public ? [] : $this->lists->where('hidden', false)->pluck('list')->all(),
            $this->is_public ? [] : $this->lists->where('hidden', true)->pluck('list')->all(),
        );
    }

    /**
     * @param  list<string>  $to  empty for everyone
     * @param  list<string>  $hidden
     * @return Builder<User>
     */
    public static function audienceOf(array $to, array $hidden): Builder
    {
        return User::query()->reachable()
            ->when($to, fn (Builder $query) => MemberLists::whereOnAny($query, $to))
            ->when($hidden, fn (Builder $query) => $query->whereNotIn('users.id', User::query()->select('users.id')->tap(fn (Builder $query) => MemberLists::whereOnAny($query, $hidden))));
    }

    public function topic(): NotificationTopic
    {
        return $this->is_public ? NotificationTopic::News : NotificationTopic::OrganizerMessages;
    }

    /** "Members only", or that it went to some of them. Never which list, because that can name people. */
    public function privacyLabel(): ?string
    {
        return match (true) {
            $this->is_public => null,
            $this->lists->where('hidden', false)->isNotEmpty() => 'Sent to you privately',
            default => 'Members only',
        };
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function published(Builder $query): void
    {
        $query->whereNotNull('published_at')->where('published_at', '<=', now());
    }

    /**
     * Published with "Email this to members" on, and not sent yet.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function dueForEmail(Builder $query): void
    {
        $query->published()->where('email_members', true)->whereNull('emailed_at');
    }

    /**
     * Email it to everyone who hears about news, once however often this is
     * called. False when it was already sent.
     */
    public function emailMembers(): bool
    {
        return DB::transaction(function (): bool {
            $sentAt = now()->startOfSecond();

            if (static::query()->dueForEmail()->whereKey($this->getKey())->update(['emailed_at' => $sentAt]) !== 1) {
                return false;
            }

            $this->forceFill(['emailed_at' => $sentAt])->syncOriginalAttribute('emailed_at');

            $this->audience()->eachById(fn (User $user) => $user->notify(new NewsPublished($this, $sentAt)));

            return true;
        });
    }

    /**
     * Members-only news is for anyone signed in with a verified email,
     * the same people who can open the member panel. If it was sent to
     * certain lists, only people on one of them see that it exists.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function visibleTo(Builder $query, ?User $user): void
    {
        if (! $user?->hasVerifiedEmail()) {
            $query->where('is_public', true);

            return;
        }

        $keys = MemberLists::keysFor($user);

        $query->where(fn (Builder $query) => $query
            ->where('is_public', true)
            ->orWhere(fn (Builder $query) => $query
                ->where(fn (Builder $query) => $query
                    ->whereDoesntHave('lists', fn (Builder $query) => $query->where('hidden', false))
                    ->orWhereHas('lists', fn (Builder $query) => $query->where('hidden', false)->whereIn('list', $keys)))
                ->whereDoesntHave('lists', fn (Builder $query) => $query->where('hidden', true)->whereIn('list', $keys))));
    }
}
