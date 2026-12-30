<?php

namespace App\Models\Concerns;

use App\Enums\Feature;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\DB;

/**
 * Whether other members can write to a user, and whom they blocked.
 */
trait TakesMessages
{
    protected function initializeTakesMessages(): void
    {
        $this->mergeCasts(['accepts_messages' => 'boolean']);
        // As in the database, for a user that was only just made.
        $this->attributes['accepts_messages'] ??= true;
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function blockedUsers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'user_blocks', 'user_id', 'blocked_id');
    }

    /** Whether either of the two blocked the other. */
    public function isBlockedWith(User $other): bool
    {
        return DB::table('user_blocks')
            ->where(fn ($query) => $query->where('user_id', $this->getKey())->where('blocked_id', $other->getKey()))
            ->orWhere(fn ($query) => $query->where('user_id', $other->getKey())->where('blocked_id', $this->getKey()))
            ->exists();
    }

    /** Only members can look people up, and only those who chose to be listed or whom they were asked to greet. */
    public function canBeFoundBy(User $other): bool
    {
        return ! $this->is($other)
            && $other->canTakePart()
            && ! $this->isSuspended()
            && ((Feature::Directory->enabled() && $this->isInDirectory())
                || ($this->greeter_id !== null && $this->greeter_id === $other->getKey()));
    }

    /** For a first message. */
    public function takesMessagesFrom(User $sender): bool
    {
        return Feature::Messages->enabled()
            && $this->canBeFoundBy($sender)
            && $this->accepts_messages
            && $this->canTakePart()
            && ! $this->isBlockedWith($sender);
    }
}
