<?php

namespace App\Notifications;

use App\Models\Registration;
use App\Models\User;

class EventReminder extends RegistrationNotification
{
    /**
     * The start time this reminder is about, as a timestamp.
     */
    public int $startsAt;

    public function __construct(Registration $registration)
    {
        parent::__construct($registration);

        $this->startsAt = $registration->event->starts_at->getTimestamp();
    }

    /**
     * An event moved while this was queued gets a new reminder for the new time instead.
     */
    public function shouldSend(User $notifiable, string $channel): bool
    {
        return parent::shouldSend($notifiable, $channel)
            && $this->registration->event->starts_at->getTimestamp() === $this->startsAt;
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
