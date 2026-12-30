<?php

namespace App\Notifications;

use App\Models\User;

class MovedUpFromWaitlist extends RegistrationNotification
{
    /**
     * Also when another email already served as the reminder, because that one
     * may not have said they have a seat. For the same reason a failed send
     * lets the reminder go out again: it is how they still hear about the seat.
     */
    public function shouldSend(User $notifiable, string $channel): bool
    {
        if (! $this->isStillWanted()) {
            return false;
        }

        $this->claimReminder();

        return true;
    }

    protected function subject(): string
    {
        return "You have a seat: {$this->registration->event->title}";
    }

    protected function intro(): string
    {
        return 'A seat opened up at **'.$this->registration->event->title.'** and you are off the waitlist. Open the attached file to add the event to your calendar.';
    }
}
