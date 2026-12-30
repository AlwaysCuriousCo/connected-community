<?php

namespace App\Notifications;

use App\Models\User;
use App\States\Registration\Maybe;
use App\Support\EventTimes;

class EventReminder extends RegistrationNotification
{
    /**
     * One start time means one email however often it was queued, and an event
     * that moves gets a new reminder. Anything dropped here stays unclaimed.
     */
    public function shouldSend(User $notifiable, string $channel): bool
    {
        return $this->isStillWanted() && $this->claimReminder();
    }

    protected function needsSeat(): bool
    {
        return false;
    }

    protected function subject(): string
    {
        return "Reminder: {$this->registration->event->title} is {$this->day()}";
    }

    protected function intro(): string
    {
        $answer = match (true) {
            $this->registration->state->equals(Maybe::class) => 'you said you might come',
            $this->registration->event->asksWhoIsGoing() => 'you said you are going',
            default => 'you have a seat',
        };

        return "This is a reminder that **{$this->registration->event->title}** is {$this->day()}, and {$answer}.";
    }

    /**
     * Worked out when the email is sent, because a late queue can cross midnight,
     * and on the reader's own calendar, where that midnight can differ.
     */
    private function day(): string
    {
        return EventTimes::for($this->registration->event, $this->registration->user)->start->isToday() ? 'today' : 'tomorrow';
    }
}
