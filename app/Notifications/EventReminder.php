<?php

namespace App\Notifications;

use App\Models\Registration;
use App\Models\User;

class EventReminder extends RegistrationNotification
{
    /**
     * A second try would find the reminder already claimed. The next hourly
     * run is the retry instead: see failed().
     */
    public int $tries = 1;

    /**
     * Claims the reminder for the event's current start time, so one start
     * time means one email however often it was queued, and an event that
     * moves gets a new reminder. Anything dropped here stays unclaimed.
     */
    public function shouldSend(User $notifiable, string $channel): bool
    {
        $event = $this->registration->event;

        return parent::shouldSend($notifiable, $channel)
            && $event->startsWithinReminderWindow()
            && Registration::query()
                ->whereKey($this->registration->getKey())
                ->where(fn ($query) => $query->whereNull('reminded_for')->orWhere('reminded_for', '!=', $event->starts_at))
                ->update(['reminded_for' => $event->starts_at]) === 1;
    }

    /**
     * The email did not go out, so let the next run try again.
     */
    public function failed(): void
    {
        Registration::query()->whereKey($this->registration->getKey())->update(['reminded_for' => null]);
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
