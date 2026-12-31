<?php

namespace App\Livewire;

use App\Enums\Feature;
use App\Models\Poll;
use App\Models\User;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * The poll on a record's page. Nothing when it has none.
 */
class PollBox extends Component
{
    #[Locked]
    public Model $subject;

    /** One answer, or several when the poll allows it. */
    public int|string|null $pick = null;

    /** @var array<int, int|string> */
    public array $picks = [];

    public bool $isChanging = false;

    /** A link in an email names an answer. It is only filled in: opening a link never votes. */
    public function mount(): void
    {
        $poll = $this->poll();
        $user = auth()->user();

        if ($poll === null || $user === null) {
            return;
        }

        $suggested = $poll->answers->firstWhere('id', request()->integer('answer'))?->id;
        $mine = $poll->picksOf($user);
        $this->fillPicks($suggested ? [$suggested, ...($poll->is_multiple ? $mine : [])] : $mine);
        $this->isChanging = $suggested !== null && ! in_array($suggested, $mine, true);
    }

    public function vote(): void
    {
        $user = $this->reader();
        $poll = $this->poll() ?? abort(404);
        $picked = $poll->is_multiple ? $this->picks : array_filter([$this->pick]);

        if ($picked === []) {
            throw ValidationException::withMessages(['pick' => 'Pick an answer first.']);
        }

        try {
            $poll->vote($user, $picked);
        } catch (DomainException $exception) {
            throw ValidationException::withMessages(['pick' => $exception->getMessage()]);
        }

        $this->isChanging = false;
    }

    public function change(): void
    {
        $this->isChanging = true;
    }

    public function withdraw(): void
    {
        try {
            $this->poll()?->vote($this->reader(), []);
        } catch (DomainException $exception) {
            throw ValidationException::withMessages(['pick' => $exception->getMessage()]);
        }

        $this->fillPicks([]);
        $this->isChanging = false;
    }

    public function render(): View
    {
        $user = auth()->user();
        $poll = $this->poll();
        $mayAnswer = $poll !== null && $user !== null && $this->subject->pollOpenTo($user);
        $mine = $mayAnswer ? $poll->picksOf($user) : [];
        $isAnswering = $mayAnswer && ! $poll->isClosed() && ($mine === [] || $this->isChanging);
        $showsNames = $poll !== null && ! $poll->is_anonymous && $this->subject->pollCanShowNames();

        return view('livewire.poll-box', [
            'poll' => $poll,
            'mayAnswer' => $mayAnswer,
            'mine' => $mine,
            'isAnswering' => $isAnswering,
            'showsNames' => $showsNames,
            // After answering, so the first votes do not steer the rest. Organizers can always look.
            'results' => $mayAnswer && (! $isAnswering || $mine !== [] || $this->subject->conversationManagedBy($user))
                ? $poll->answers()->withCount('voters')->when($showsNames, fn ($query) => $query->with('voters:id,name'))->get()
                : null,
            'people' => $mayAnswer ? $poll->people() : 0,
        ]);
    }

    /** @param  array<int, int>  $ids */
    private function fillPicks(array $ids): void
    {
        $this->pick = $ids[0] ?? null;
        $this->picks = array_values(array_unique($ids));
    }

    private function poll(): ?Poll
    {
        return Feature::Polls->enabled() ? $this->subject->poll : null;
    }

    /** Asked again on every action: access can end while the page is open. */
    private function reader(): User
    {
        $user = auth()->user();
        abort_unless($user !== null && $this->subject->pollOpenTo($user), 403);

        return $user;
    }
}
