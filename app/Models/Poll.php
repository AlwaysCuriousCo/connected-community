<?php

namespace App\Models;

use DomainException;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Facades\DB;

/**
 * A question with answers to pick from, on a record that uses HasPoll.
 */
#[Fillable(['question', 'is_multiple', 'is_anonymous', 'closes_at'])]
class Poll extends Model
{
    public const MAX_ANSWERS = 10;

    protected $attributes = ['is_multiple' => false, 'is_anonymous' => false];

    protected function casts(): array
    {
        return ['is_multiple' => 'boolean', 'is_anonymous' => 'boolean', 'closes_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        // People who answered were promised that nobody sees their name.
        static::updating(function (self $poll): void {
            if ($poll->getOriginal('is_anonymous') && $poll->hasVotes()) {
                $poll->is_anonymous = true;
            }
        });
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return HasMany<PollAnswer, $this>
     */
    public function answers(): HasMany
    {
        return $this->hasMany(PollAnswer::class)->orderBy('sort_order')->orderBy('id');
    }

    public function isClosed(): bool
    {
        return (bool) $this->closes_at?->isPast();
    }

    public function hasVotes(): bool
    {
        return $this->answers()->whereHas('voters')->exists();
    }

    /** @return array<int, int> the answers this person picked */
    public function picksOf(User $user): array
    {
        return $this->answers()->whereHas('voters', fn (Builder $query) => $query->whereKey($user))->pluck('id')->all();
    }

    /** How many people answered, which is fewer than the votes when several can be picked. */
    public function people(): int
    {
        return DB::table('poll_votes')->whereIn('poll_answer_id', $this->answers()->reorder()->select('id'))->distinct()->count('user_id');
    }

    /**
     * Replaces what they picked before. Nothing picked takes their answer back.
     *
     * @param  array<int, int|string>  $answerIds
     *
     * @throws DomainException when they cannot answer
     */
    public function vote(User $user, array $answerIds): void
    {
        DB::transaction(function () use ($user, $answerIds): void {
            // One at a time, so two quick taps cannot leave two answers.
            $poll = static::query()->lockForUpdate()->findOrFail($this->getKey());

            if ($poll->isClosed() || ! $poll->subject?->pollOpenTo($user)) {
                throw new DomainException('This poll is closed.');
            }

            $picked = $poll->answers()->whereKey($answerIds)->limit($poll->is_multiple ? self::MAX_ANSWERS : 1)->get();

            // The answers changed while their page was open. What they said before still stands.
            if ($answerIds !== [] && $picked->isEmpty()) {
                throw new DomainException('These answers have changed. Please reload the page and pick again.');
            }

            // Told now that nobody sees their name, so it stays that way when more people may read it later.
            if (! $poll->is_anonymous && ! $poll->subject->pollCanShowNames()) {
                $poll->update(['is_anonymous' => true]);
            }

            DB::table('poll_votes')->where('user_id', $user->getKey())->whereIn('poll_answer_id', $poll->answers()->reorder()->pluck('id'))->delete();
            $picked->each(fn (PollAnswer $answer) => $answer->voters()->attach($user));
        });
    }

    /** Down to one answer for each person: the first of those they picked. */
    public function keepOnePickEach(): void
    {
        $answerIds = $this->answers()->pluck('id');
        $votes = fn () => DB::table('poll_votes')->whereIn('poll_answer_id', $answerIds);

        foreach ($votes()->groupBy('user_id')->havingRaw('count(*) > 1')->pluck('user_id') as $userId) {
            $picks = $votes()->where('user_id', $userId)->pluck('poll_answer_id');
            $first = $answerIds->first(fn (int $id): bool => $picks->contains($id));
            $votes()->where('user_id', $userId)->where('poll_answer_id', '!=', $first)->delete();
        }
    }

    /**
     * Keeps the votes on every answer that is still there with the same words.
     *
     * @param  array<int, string>  $labels
     */
    public function setAnswers(array $labels): void
    {
        $this->answers()->whereNotIn('label', $labels)->delete();

        foreach (array_values($labels) as $index => $label) {
            $this->answers()->updateOrCreate(['label' => $label], ['sort_order' => $index + 1]);
        }

        $this->unsetRelation('answers');
    }
}
