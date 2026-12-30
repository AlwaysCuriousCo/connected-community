<?php

namespace App\Notifications;

use App\Models\User;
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

    protected function subject(): string
    {
        return "Reminder: {$this->registration->event->title} is {$this->day()}";
    }

    protected function intro(): string
    {
        return "This is a reminder that **{$this->registration->event->title}** is {$this->day()}, and you have a seat.";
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
