<?php

namespace App\Models;

use App\Enums\ResourceCategory;
use App\Enums\ResourceType;
use App\Enums\Role;
use App\Events\ResourceShared;
use App\Support\MemberFeed;
use Database\Factories\LibraryItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Number;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Storyfeed\Concerns\InteractsWithFeed;
use Storyfeed\Contracts\Feedable;
use Storyfeed\FeedContext;
use Storyfeed\FeedMedia;

/**
 * A file or link in the resources library. Hidden until a community
 * manager approves it. Files sit on a private disk and are only served
 * through resources.file, which checks isVisibleTo().
 */
#[Fillable(['title', 'description', 'category', 'type', 'url', 'event_id', 'submitted_by', 'is_public', 'approved_at', 'group_id'])]
class LibraryItem extends Model implements Feedable, HasMedia
{
    /** @use HasFactory<LibraryItemFactory> */
    use Concerns\HasConversation, HasFactory, InteractsWithFeed, InteractsWithMedia;

    public const MEDIA_COLLECTION = 'file';

    /** Uploads we accept. None of these run scripts when a browser opens them. */
    public const FILE_TYPES = [
        'application/pdf',
        'application/msword',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'application/vnd.ms-powerpoint',
        'application/vnd.openxmlformats-officedocument.presentationml.presentation',
        'application/vnd.ms-excel',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'image/jpeg',
        'image/png',
        'image/webp',
    ];

    protected function casts(): array
    {
        return [
            'category' => ResourceCategory::class,
            'type' => ResourceType::class,
            'is_public' => 'boolean',
            'approved_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // Switching between file and link leaves nothing behind.
        static::saving(function (self $resource): void {
            if ($resource->is_public && Group::query()->whereKey($resource->group_id)->where('is_private', true)->exists()) {
                $resource->is_public = false;
            }

            if ($resource->type === ResourceType::File) {
                $resource->url = null;
            }
        });

        static::saved(function (self $resource): void {
            if ($resource->type === ResourceType::Link) {
                $resource->clearMediaCollection(self::MEDIA_COLLECTION);
            }
        });

        static::created(fn (self $resource) => ResourceShared::dispatch($resource));

        static::updated(function (self $resource): void {
            if ($resource->isApproved() && $resource->getOriginal('approved_at') === null) {
                ResourceShared::dispatch($resource);
            }
        });
    }

    /** Where the story feed links to. */
    public static function feedMedia(FeedContext $context): ?FeedMedia
    {
        return FeedMedia::make($context->feed() === MemberFeed::name()
            ? $context->model()?->openUrl()
            : route('filament.community.resources.resources.edit', ['record' => $context->routeKey()]));
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection(self::MEDIA_COLLECTION)
            ->useDisk(config('filesystems.resources') ?? 'local')
            ->singleFile();
    }

    public function conversationTitle(): string
    {
        return $this->title;
    }

    public function conversationUrl(): string
    {
        return route('resources.show', $this);
    }

    public function conversationOpenTo(User $user): bool
    {
        return $this->isApproved() && $user->canTakePart() && $this->isVisibleTo($user);
    }

    /** @return array<int, int> */
    public function conversationFollowerIds(): array
    {
        return array_filter([$this->submitted_by]);
    }

    /**
     * @return BelongsTo<Event, $this>
     */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /**
     * The group it was shared with. When that is private, so is this.
     *
     * @return BelongsTo<Group, $this>
     */
    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function approved(Builder $query): void
    {
        $query->whereNotNull('approved_at');
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function pending(Builder $query): void
    {
        $query->whereNull('approved_at');
    }

    /**
     * What this visitor finds in the library: approved items only, and
     * members-only ones just for members and community managers. What is in
     * a private group is only for the people in it.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function visibleTo(Builder $query, ?User $user): void
    {
        $query->approved()->where(fn (Builder $query) => $query
            ->whereNull('group_id')
            ->orWhereHas('group', fn (Builder $query) => $query->openTo($user)));

        if (! self::seesMembersOnly($user)) {
            $query->where('is_public', true);
        }
    }

    /**
     * Whether this visitor may open the item itself. On top of what the
     * library lists, submitters and managers can open pending items.
     */
    public function isVisibleTo(?User $user): bool
    {
        if ($user && self::isManagedBy($user)) {
            return true;
        }

        // Also for what they shared there themselves, because the group talks about it.
        if ($this->group?->is_private && ! ($user && $this->group->hasMember($user))) {
            return false;
        }

        return ($user && $this->submitted_by === $user->getKey())
            || ($this->isApproved() && ($this->is_public || self::seesMembersOnly($user)));
    }

    public static function seesMembersOnly(?User $user): bool
    {
        return $user !== null && ($user->isMember() || self::isManagedBy($user));
    }

    private static function isManagedBy(User $user): bool
    {
        return $user->hasAnyRole(Role::panels()['community']);
    }

    /** Uploads need a private disk; without one the library takes links only. */
    public static function acceptsFiles(): bool
    {
        return filled(config('filesystems.resources'));
    }

    public function isApproved(): bool
    {
        return $this->approved_at !== null;
    }

    public function approve(): void
    {
        $this->update(['approved_at' => now()]);
    }

    public function unpublish(): void
    {
        $this->update(['approved_at' => null]);
    }

    public function file(): ?Media
    {
        return $this->getFirstMedia(self::MEDIA_COLLECTION);
    }

    /** Where to open it: the external link, or the permission-checked file route. */
    public function openUrl(): string
    {
        return $this->type === ResourceType::Link ? (string) $this->url : route('resources.file', $this);
    }

    /** "PDF · 2 MB" for files, the website name for links. */
    public function sourceLabel(): string
    {
        if ($this->type === ResourceType::Link) {
            return str((string) parse_url((string) $this->url, PHP_URL_HOST))->chopStart('www.')->toString();
        }

        $file = $this->file();

        return $file ? strtoupper($file->extension).' · '.Number::fileSize($file->size) : 'File missing';
    }
}
