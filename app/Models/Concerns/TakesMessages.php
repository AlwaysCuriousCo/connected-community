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

    /** For a first message. Only people who chose to be listed can be found and written to. */
    public function takesMessagesFrom(User $sender): bool
    {
        return Feature::Messages->enabled()
            && Feature::Directory->enabled()
            && ! $this->is($sender)
            && $this->accepts_messages
            && $this->isInDirectory()
            && $this->canTakePart()
            && $sender->canTakePart()
            && ! $this->isBlockedWith($sender);
    }
}
