<?php

namespace App\Livewire;

use App\Enums\Feature;
use App\Models\Event;
use App\Models\HelpSlot;
use App\Models\User;
use DomainException;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * The jobs at an event, for members to take on.
 */
class HelpWanted extends Component
{
    #[Locked]
    public Event $event;

    public function claim(int $slotId): void
    {
        $user = $this->helper();
        $this->resetErrorBag();

        try {
            $this->slot($slotId)->assign($user);
        } catch (DomainException $exception) {
            $this->addError('help', $exception->getMessage());
        }
    }

    public function withdraw(int $slotId): void
    {
        $this->slot($slotId)->release(auth()->user() ?? abort(403), tellOrganizers: true);
    }

    public function render(): View
    {
        $user = auth()->user();
        $slots = Feature::HelpWanted->enabled() && $this->event->isExpected() && $this->event->detailsVisibleTo($user)
            ? $this->event->helpSlots()->with('offers.user')->get()
            : collect();

        return view('livewire.help-wanted', [
            'jobs' => $slots,
            'mayHelp' => $user !== null && $this->event->helpOpenTo($user),
            'seesNames' => $user?->managesLocation($this->event->location_id) ?? false,
            'needsSeat' => $user !== null
                && ! $this->event->isDropIn()
                && $slots->contains(fn (HelpSlot $slot): bool => $slot->offers->contains('user_id', $user->getKey()))
                && ! $this->event->peopleExpectingIt()->whereBelongsTo($user)->exists(),
        ]);
    }

    private function slot(int $id): HelpSlot
    {
        abort_unless(Feature::HelpWanted->enabled() && $this->event->isExpected(), 403);

        return $this->event->helpSlots()->findOrFail($id);
    }

    /** Asked again on every action: access can end while the page is open. */
    private function helper(): User
    {
        $user = auth()->user();
        abort_unless($user !== null && $this->event->helpOpenTo($user), 403);

        return $user;
    }
}
