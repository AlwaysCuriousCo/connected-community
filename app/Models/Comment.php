<?php

namespace App\Models;

use App\Models\Concerns\Moderated;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Spatie\Image\Enums\Fit;
use Spatie\Image\Image;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\TemporaryDirectory\TemporaryDirectory;

/**
 * One thing somebody said in a conversation: plain text and photos.
 */
#[Fillable(['body'])]
class Comment extends Model implements HasMedia
{
    use InteractsWithMedia, Moderated;

    public const MAX_LENGTH = 5000;

    public const MAX_PHOTOS = 4;

    /** On the longest side. Drawing a larger one again takes too much memory. */
    public const MAX_PHOTO_PIXELS = 6000;

    protected function casts(): array
    {
        return ['mentions' => 'array', 'edited_at' => 'datetime', 'hidden_at' => 'datetime', 'pinned_at' => 'datetime'];
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('photos')->useDisk(config('filesystems.resources') ?? 'local');
    }

    /**
     * @return BelongsTo<Conversation, $this>
     */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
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

    /** Whether the text says @Their Name, and not the start of a longer one. */
    public function names(User $user): bool
    {
        return Str::isMatch('/@'.preg_quote($user->name, '/').'(?![\p{L}\p{N}])/u', $this->body);
    }

    /**
     * Drawn again before it is kept, which shrinks it and drops what phones
     * add, such as where it was taken.
     */
    public function addPhoto(string $path): void
    {
        $directory = TemporaryDirectory::make();

        try {
            $copy = $directory->path('photo.jpg');
            Image::load($path)->fit(Fit::Max, 1600, 1600)->save($copy);
            $this->addMedia($copy)->toMediaCollection('photos');
        } finally {
            $directory->delete();
        }
    }

    public function moderationExcerpt(): string
    {
        return $this->body ?: 'Photos only';
    }

    public function moderatedBy(User $user): bool
    {
        return (bool) $this->conversation->subject?->conversationManagedBy($user);
    }

    public function announce(): void
    {
        $this->conversation->tell($this);
    }

    /** Straight to this comment, however long the conversation is. */
    public function url(): string
    {
        return $this->conversation->subject->conversationUrl()."?comment={$this->getKey()}#comment-{$this->getKey()}";
    }

    /** The text with links and names marked, safe to print. */
    public function html(): HtmlString
    {
        $html = preg_replace(
            '~https?://[^\s<]+[^\s<.,;:!?)\'"]~',
            '<a href="$0" rel="nofollow ugc noopener" target="_blank" class="underline">$0</a>',
            e($this->body),
        );

        foreach ($this->mentions ?? [] as $mention) {
            $html = str_replace('@'.e($mention['name']), '<strong>@'.e($mention['name']).'</strong>', $html);
        }

        return new HtmlString(nl2br($html, false));
    }
}
