<?php

namespace App\Notifications;

use App\Models\User;

class EventReminder extends RegistrationNotification
{
    /**
     * A second try would find the reminder already claimed. The next hourly
     * run is the retry instead, because failed() releases the claim.
     */
    public int $tries = 1;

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
     * Worked out when the email is sent, because a late queue can cross midnight.
     */
    private function day(): string
    {
        return $this->registration->event->starts_at->isToday() ? 'today' : 'tomorrow';
    }
}
