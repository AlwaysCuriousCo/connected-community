<?php

namespace App\Models\Concerns;

use App\Models\Conversation;
use App\Models\User;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Database\Eloquent\Relations\MorphOne;

/**
 * Lets people talk about a record: one conversation, made when somebody
 * writes first. Show it with <livewire:conversation-thread :subject="$record" />.
 */
trait HasConversation
{
    protected static function bootHasConversation(): void
    {
        // No return value: anything but null stops the hooks after this one.
        static::deleting(function (self $record): void {
            $record->conversation()->first()?->delete();
        });
    }

    /**
     * @return MorphOne<Conversation, $this>
     */
    public function conversation(): MorphOne
    {
        return $this->morphOne(Conversation::class, 'subject');
    }

    /** What people are talking about, for the subject of emails. */
    abstract public function conversationTitle(): string;

    /** The page the conversation is on. */
    abstract public function conversationUrl(): string;

    /** Who may read it and join in. Never wider than who may see the record itself. */
    abstract public function conversationOpenTo(User $user): bool;

    /** Whether someone who may read it can also write now. */
    public function conversationTakesWritingFrom(User $user): bool
    {
        return true;
    }

    /** Between the people in it only: no organizers, no names from the directory, no review beforehand. */
    public function conversationIsPrivate(): bool
    {
        return false;
    }

    /** Who may lock it and remove what others wrote. */
    public function conversationManagedBy(User $user): bool
    {
        return $user->managesCommunity();
    }

    /**
     * Ids of people who hear about it without having written, such as everyone signed up for an event.
     *
     * @return Builder|array<int, int>
     */
    public function conversationFollowerIds(): Builder|array
    {
        return [];
    }
}
