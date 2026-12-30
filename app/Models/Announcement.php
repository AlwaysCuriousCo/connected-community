<?php

namespace App\Models;

use App\Enums\AnnouncementType;
use App\Notifications\NewsPublished;
use Database\Factories\AnnouncementFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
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
    use Concerns\AnnouncesPublishing, Concerns\HasCover, HasFactory, InteractsWithFeed;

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

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /** Where the story feed links to. */
    public static function feedMedia(FeedContext $context): ?FeedMedia
    {
        return FeedMedia::make(route('filament.community.resources.announcements.edit', ['record' => $context->routeKey()]));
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

            User::query()->reachable()->eachById(fn (User $user) => $user->notify(new NewsPublished($this, $sentAt)));

            return true;
        });
    }

    /**
     * Members-only news is for anyone signed in with a verified email,
     * the same people who can open the member panel.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function visibleTo(Builder $query, ?User $user): void
    {
        if (! $user?->hasVerifiedEmail()) {
            $query->where('is_public', true);
        }
    }
}
