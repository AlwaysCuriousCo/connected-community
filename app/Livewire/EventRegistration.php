<?php

namespace App\Livewire;

use App\Enums\Feature;
use App\Models\Event;
use App\Models\Registration;
use App\Models\User;
use App\Support\Attendees;
use App\Support\SignIn;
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

    /** Finish the registration that sent someone off to sign in. */
    public function mount(): void
    {
        $user = auth()->user();

        if ($user === null || ! SignIn::wasRegisteringFor($this->event)) {
            return;
        }

        $this->register();

        // A new account may have to verify its address first. Bring them back after that too.
        if ($this->getErrorBag()->isNotEmpty() && ! $user->hasVerifiedEmail()) {
            SignIn::returnToRegister($this->event);
        }
    }

    public function signIn(bool $newAccount = false): void
    {
        SignIn::returnToRegister($this->event);

        $this->redirectRoute($newAccount ? 'filament.member.auth.register' : 'filament.member.auth.login');
    }

    public function register(): void
    {
        $user = auth()->user();

        if ($user === null) {
            $this->signIn();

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
