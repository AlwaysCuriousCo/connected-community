<?php

namespace App\Models;

use App\Enums\Feature;
use App\Enums\ReactionKind;
use App\Enums\Role;
use App\Models\Concerns\AsksWhoKnows;
use App\Models\Concerns\HasConversation;
use App\Models\Concerns\HasPhotos;
use App\Models\Concerns\HasReactions;
use App\Models\Concerns\HasTerms;
use App\Models\Concerns\Moderated;
use App\Notifications\QuestionAsked;
use App\Support\MemberText;
use Database\Factories\PostFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\HtmlString;
use Spatie\MediaLibrary\HasMedia;

/**
 * Something a member shows, tells or asks. Members only. Everything else
 * people say about it is in its conversation.
 */
#[Fillable(['title', 'body', 'post_type_id'])]
class Post extends Model implements HasMedia
{
    /** @use HasFactory<PostFactory> */
    use AsksWhoKnows, HasConversation, HasFactory, HasPhotos, HasReactions, HasTerms, Moderated;

    protected function casts(): array
    {
        return ['solved_at' => 'datetime', 'hidden_at' => 'datetime', 'edited_at' => 'datetime', 'asked_again_at' => 'datetime'];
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
        return Feature::Posts->enabled() && $user->canTakePart() && $this->isShownTo($user);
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
     * Praise does not fit a question, but wanting an evening about it does.
     *
     * @return array<int, ReactionKind>
     */
    public function reactionKinds(): array
    {
        return $this->type->is_question ? [ReactionKind::WouldCome] : ReactionKind::cases();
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
