<?php

namespace App\Notifications;

use App\Models\User;
use App\States\Registration\Waitlisted;

class WaitlistJoined extends RegistrationNotification
{
    /** Says nothing that could replace the reminder, so it does not claim it. */
    public function shouldSend(User $notifiable, string $channel): bool
    {
        return $this->registration->state->equals(Waitlisted::class)
            && ! $notifiable->isSuspended()
            && $this->registration->event->isExpected();
    }

    protected function isNews(): bool
    {
        return false;
    }

    protected function subject(): string
    {
        return "You're on the waitlist: {$this->registration->event->title}";
    }

    protected function intro(): string
    {
        return "**{$this->registration->event->title}** is full, so you are on the waitlist. If a seat opens you get it automatically, and we email you straight away.";
    }

    protected function attachesCalendar(): bool
    {
        return false;
    }

    protected function closing(): string
    {
        return 'No longer interested? You can leave the waitlist on the event page.';
    }
}
