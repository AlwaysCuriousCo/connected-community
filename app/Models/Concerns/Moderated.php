<?php

namespace App\Models\Concerns;

use App\Enums\CaseReason;
use App\Enums\Feature;
use App\Enums\Role;
use App\Models\ModerationCase;
use App\Models\User;
use App\Notifications\ReviewNeeded;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * For things members write, on a table with `user_id` and `hidden_at`. A
 * newcomer's first one waits for an organizer, members can report the rest,
 * and what is hidden stays visible to its author and to organizers.
 */
trait Moderated
{
    protected static function bootModerated(): void
    {
        // No return value: anything but null stops the hooks after this one.
        static::deleting(function (self $record): void {
            $record->cases()->delete();
        });
    }

    /** What organizers read in the queue. */
    abstract public function moderationExcerpt(): string;

    /** Tell people about it. Called when it is first shown, which can be after a review. */
    abstract public function announce(): void;

    /** Whether showing it again is news, because it changed into something else while it was hidden. */
    protected function isStillToAnnounce(): bool
    {
        return false;
    }

    abstract public function moderatedBy(User $user): bool;

    /**
     * @return MorphMany<ModerationCase, $this>
     */
    public function cases(): MorphMany
    {
        return $this->morphMany(ModerationCase::class, 'subject');
    }

    /**
     * Hidden for others, or written by someone who is suspended. Pass true
     * for people who manage this, who see everything.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function shownTo(Builder $query, User $user, bool $manages = false): void
    {
        if ($manages) {
            return;
        }

        $query->where(fn (Builder $query) => $query
            ->where($this->qualifyColumn('user_id'), $user->getKey())
            ->orWhere(fn (Builder $query) => $query->shownToEveryone()));
    }

    /**
     * What anybody the subject is open to can read.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function shownToEveryone(Builder $query): void
    {
        $query->whereNull($this->qualifyColumn('hidden_at'))
            ->whereDoesntHave('author', fn (Builder $query) => $query->whereNotNull('suspended_at'));
    }

    public function isShownTo(User $user): bool
    {
        return static::query()->shownTo($user, $this->moderatedBy($user))->whereKey($this)->exists();
    }

    public function isHidden(): bool
    {
        return $this->hidden_at !== null;
    }

    public function isWaitingForReview(): bool
    {
        return $this->isHidden() && $this->cases->contains(fn (ModerationCase $case): bool => $case->reason === CaseReason::FirstPost && $case->resolved_at === null);
    }

    /** Call right after saving: holds a newcomer's words back, and announces everyone else's. */
    public function publishOrHold(): void
    {
        if (! Feature::HoldFirstPosts->enabled() || $this->author->isTrusted()) {
            $this->announce();

            return;
        }

        $this->forceFill(['hidden_at' => now()])->save();
        $this->openCase(CaseReason::FirstPost);
    }

    /** Once per person while nobody has looked at it yet. */
    public function report(User $reporter, ?string $note = null): void
    {
        if ($this->cases()->open()->whereBelongsTo($reporter, 'reporter')->doesntExist()) {
            $this->openCase(CaseReason::Reported, $reporter, $note);
        }
    }

    /** Fine as it is. Whoever wrote it is not held back again. */
    public function approve(User $by): void
    {
        DB::transaction(function () use ($by): void {
            $record = static::query()->lockForUpdate()->findOrFail($this->getKey());
            $wasHidden = $record->isHidden();
            $isWaiting = $record->isWaitingForReview();

            $record->forceFill(['hidden_at' => null])->save();
            $record->closeCases($by);

            if ($isWaiting) {
                $record->author?->trust();
            }

            if ($isWaiting || ($wasHidden && $record->isStillToAnnounce())) {
                $record->announce();
            }
        });

        $this->refresh();
    }

    public function hide(User $by): void
    {
        DB::transaction(function () use ($by): void {
            $this->forceFill(['hidden_at' => $this->hidden_at ?? now()])->save();
            $this->closeCases($by);
        });
    }

    private function closeCases(User $by): void
    {
        $this->cases()->open()->update(['resolved_at' => now(), 'resolved_by' => $by->getKey()]);
        $this->unsetRelation('cases');
    }

    private function openCase(CaseReason $reason, ?User $reporter = null, ?string $note = null): void
    {
        // One email for a full queue, not one for each thing in it.
        $wasEmpty = ModerationCase::query()->open()->doesntExist();

        // Kept as it was, because the author can still change it.
        $case = $this->cases()->create([
            'reason' => $reason,
            'note' => $note === null || trim($note) === '' ? null : trim($note),
            'excerpt' => Str::limit($this->moderationExcerpt(), 2000),
            'reported_by' => $reporter?->getKey(),
        ]);

        if ($wasEmpty) {
            User::query()->reachable()->withRole(Role::panels()['community'])
                ->eachById(fn (User $user) => $user->notify(new ReviewNeeded($case)));
        }
    }
}
