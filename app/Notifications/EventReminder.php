<?php

namespace App\Notifications;

class EventReminder extends RegistrationNotification
{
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
