<?php

namespace App\Livewire;

use App\Enums\Feature;
use App\Models\Event;
use App\Models\Registration;
use App\Models\User;
use App\Support\Attendees;
use DomainException;
use Illuminate\View\View;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * Register / cancel / waitlist box on the public event page.
 */
class EventRegistration extends Component
{
    public Event $event;

    public function register(): void
    {
        $user = auth()->user();

        if ($user === null) {
            $this->redirectRoute('filament.member.auth.login');

            return;
        }

        try {
            $this->event->register($user);
        } catch (DomainException $exception) {
            $this->addError('registration', $exception->getMessage());
        }

        unset($this->registration);
    }

    public function cancel(): void
    {
        $this->registration?->cancel();

        unset($this->registration);
    }

    public function rsvp(bool $maybe = false): void
    {
        abort_unless(Feature::Attendees->enabled() && auth()->user() instanceof User, 403);

        try {
            $this->event->rsvp(auth()->user(), $maybe);
        } catch (DomainException $exception) {
            $this->addError('registration', $exception->getMessage());
        }

        unset($this->registration);
    }

    #[Computed]
    public function registration(): ?Registration
    {
        $user = auth()->user();

        return $user ? $this->event->registrations()->whereBelongsTo($user)->first() : null;
    }

    public function render(): View
    {
        $user = auth()->user();

        return view('livewire.event-registration', [
            'attendees' => Attendees::shownTo($user, $this->event) ? Attendees::of($this->event) : null,
            'seatsRemaining' => $this->event->seatsRemaining(),
            'ineligibilityReason' => $user ? $this->event->ineligibilityReason($user) : null,
        ]);
    }
}
