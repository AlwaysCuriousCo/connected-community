<?php

namespace App\Notifications;

use App\Models\User;
use App\States\Registration\Cancelled;
use App\Support\MailText;
use Illuminate\Notifications\Messages\MailMessage;

class EventCancelled extends RegistrationNotification
{
    /** Unlike the reminder, there is no later email to fall back on, so try again. */
    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [60, 600];

    public function shouldSend(User $notifiable, string $channel): bool
    {
        return $this->registration->event->isCancelled()
            && $this->registration->event->starts_at->isFuture()
            && ! $this->registration->state->equals(Cancelled::class)
            && ! $notifiable->isSuspended();
    }

    public function failed(): void
    {
        //
    }

    protected function subject(): string
    {
        return "Cancelled: {$this->registration->event->title}";
    }

    protected function intro(): string
    {
        return "**{$this->registration->event->title}** is cancelled. Sorry about that. Open the attached file to take it off your calendar.";
    }

    protected function closing(): string
    {
        return 'You do not need to do anything else.';
    }

    public function toMail(User $notifiable): MailMessage
    {
        $message = parent::toMail($notifiable);

        $event = $this->registration->event;

        if (filled($note = $event->cancellation_note) && $event->detailsVisibleTo($notifiable)) {
            array_splice($message->introLines, 1, 0, [MailText::plain($note)]);
        }

        return $message;
    }
}
