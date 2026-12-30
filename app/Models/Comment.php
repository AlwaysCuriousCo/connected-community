<?php

namespace App\Models;

use App\Enums\ReactionKind;
use App\Models\Concerns\HasPhotos;
use App\Models\Concerns\HasReactions;
use App\Models\Concerns\Moderated;
use App\Support\MemberText;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Spatie\MediaLibrary\HasMedia;

/**
 * One thing somebody said in a conversation: plain text and photos.
 */
#[Fillable(['body'])]
class Comment extends Model implements HasMedia
{
    use HasPhotos, HasReactions, Moderated;

    public const MAX_LENGTH = 5000;

    protected function casts(): array
    {
        return ['mentions' => 'array', 'edited_at' => 'datetime', 'hidden_at' => 'datetime', 'pinned_at' => 'datetime'];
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

    /** @return array<int, ReactionKind> */
    public function reactionKinds(): array
    {
        return [ReactionKind::NiceWork, ReactionKind::Helpful];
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
        return MemberText::html($this->body, $this->mentions ?? []);
    }
}
