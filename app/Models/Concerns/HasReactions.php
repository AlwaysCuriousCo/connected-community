<?php

namespace App\Models\Concerns;

use App\Enums\ReactionKind;
use App\Models\Reaction;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Lets people answer something with one tap. Show it with
 * <x-reactions :subject="$record" /> inside a Livewire component that has a
 * react() method. Checking who may see the record is up to that component.
 */
trait HasReactions
{
    protected static function bootHasReactions(): void
    {
        // No return value: anything but null stops the hooks after this one.
        static::deleting(function (self $record): void {
            $record->reactions()->delete();
        });
    }

    /** Whether it was written by this person, who cannot thank themselves. */
    abstract public function isBy(User $user): bool;

    /**
     * The ones that make sense here.
     *
     * @return array<int, ReactionKind>
     */
    abstract public function reactionKinds(): array;

    /**
     * @return MorphMany<Reaction, $this>
     */
    public function reactions(): MorphMany
    {
        return $this->morphMany(Reaction::class, 'subject');
    }

    /** Tapping again takes it back. */
    public function react(User $user, ReactionKind $kind): void
    {
        if ($this->isBy($user) || ! in_array($kind, $this->reactionKinds(), true)) {
            return;
        }

        $mine = ['user_id' => $user->getKey(), 'kind' => $kind];

        if (! $this->reactions()->where($mine)->delete()) {
            $this->reactions()->createOrFirst($mine);
        }

        $this->unsetRelation('reactions');
    }
}
