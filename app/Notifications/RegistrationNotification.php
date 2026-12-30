<?php

namespace App\Notifications;

use App\Models\Registration;
use App\Models\User;
use App\States\Registration\Confirmed;
use App\Support\EventCalendar;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Shared email about a confirmed seat: when, where, and a calendar file.
 */
abstract class RegistrationNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public bool $deleteWhenMissingModels = true;

    public function __construct(public Registration $registration)
    {
        $this->afterCommit();
    }

    abstract protected function subject(): string;

    abstract protected function intro(): string;

    /**
     * @return array<int, string>
     */
    public function via(User $notifiable): array
    {
        return ['mail'];
    }

    /**
     * Runs in the queue worker, so a seat cancelled or an event unpublished in
     * the meantime sends nothing.
     */
    public function shouldSend(User $notifiable, string $channel): bool
    {
        $event = $this->registration->event;

        return $this->registration->state->equals(Confirmed::class)
            && $event->published_at?->isPast()
            && $event->starts_at->isFuture();
    }

    public function toMail(User $notifiable): MailMessage
    {
        $event = $this->registration->event;
        $showDetails = $event->detailsVisibleTo($notifiable);
        $location = $showDetails ? $event->location : null;

        $when = $event->starts_at->format('l, F j, Y, g:i A');

        if ($event->ends_at) {
            $when .= ' to '.$event->ends_at->format($event->ends_at->isSameDay($event->starts_at) ? 'g:i A' : 'l, F j, g:i A');
        }

        $message = (new MailMessage)
            ->subject($this->subject())
            ->greeting("Hi {$notifiable->name},")
            ->line($this->intro())
            ->line("**When:** {$when}");

        if ($location) {
            $address = $location->mapUrl() ? "[{$location->address}]({$location->mapUrl()})" : null;
            $message->line('**Where:** '.collect([$location->name, $address])->filter()->join(', '));
        }

        if ($showDetails && $event->stream_url) {
            $message->line("**Live stream:** [Watch online]({$event->stream_url})");
        }

        if ($event->price_cents > 0 && ! $this->registration->paid_at) {
            $message->line("Payment of {$event->priceLabel()} is due before the event.");
        }

        return $message
            ->action('View the event', route('events.show', $event))
            ->line("Can't make it? Please cancel on the event page so someone else can have your seat.")
            ->attachData(EventCalendar::for($event, $notifiable), EventCalendar::filename($event), ['mime' => 'text/calendar']);
    }
}
