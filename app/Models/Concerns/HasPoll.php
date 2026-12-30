<?php

namespace App\Models\Concerns;

use App\Enums\Feature;
use App\Models\Poll;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Lets a record ask one question with answers to pick from. Needs
 * HasConversation, whose rules also decide who may answer. Show it with
 * <livewire:poll-box :subject="$record" />, and put PollFields in its form.
 */
trait HasPoll
{
    protected static function bootHasPoll(): void
    {
        // No return value: anything but null stops the hooks after this one.
        static::deleting(function (self $record): void {
            $record->poll()->delete();
        });
    }

    /**
     * @return MorphOne<Poll, $this>
     */
    public function poll(): MorphOne
    {
        return $this->morphOne(Poll::class, 'subject');
    }

    /** Who may answer, and see the results after that. */
    public function pollOpenTo(User $user): bool
    {
        return Feature::Polls->enabled() && ! $user->isSuspended() && $this->conversationOpenTo($user);
    }

    /** Whether the people who may answer may also know of each other. */
    public function pollCanShowNames(): bool
    {
        return true;
    }

    /**
     * Add, change or, without a question, remove the poll.
     *
     * @param  string  $answers  one on each line
     */
    public function setPoll(?string $question, string $answers, bool $isMultiple = false, bool $isAnonymous = false, ?CarbonInterface $closesAt = null): void
    {
        $labels = self::pollLabels($answers);

        DB::transaction(function () use ($question, $labels, $isMultiple, $isAnonymous, $closesAt): void {
            if (blank($question) || count($labels) < 2) {
                $this->poll()->delete();
            } else {
                $poll = $this->poll()->updateOrCreate([], [
                    'question' => trim($question), 'is_multiple' => $isMultiple, 'is_anonymous' => $isAnonymous, 'closes_at' => $closesAt,
                ]);
                $poll->setAnswers($labels);

                if (! $isMultiple) {
                    $poll->keepOnePickEach();
                }
            }
        });

        $this->unsetRelation('poll');
    }

    /**
     * @return array<int, string>
     */
    public static function pollLabels(string $answers): array
    {
        return Str::of($answers)->explode("\n")
            ->map(fn (string $line): string => Str::limit(trim($line), 200, ''))
            ->filter()->unique()->take(Poll::MAX_ANSWERS)->values()->all();
    }
}
