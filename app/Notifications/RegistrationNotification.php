<?php

namespace App\Notifications;

use App\Models\Registration;
use App\Models\User;
use App\Support\EventCalendar;
use App\Support\EventTimes;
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

    /**
     * A second try would find the reminder already claimed. failed() releases
     * the claim instead, and the next hourly run is the retry.
     */
    public int $tries = 1;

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
     * Runs in the queue worker. Within a day of the start any of these emails
     * is also the reminder, so whichever goes out first is the only one.
     */
    public function shouldSend(User $notifiable, string $channel): bool
    {
        return $this->isStillWanted()
            && (! $this->registration->event->startsWithinReminderWindow() || $this->claimReminder());
    }

    /** Remember the time and place this person was told. */
    public function afterSending(User $notifiable, string $channel, mixed $response): void
    {
        Registration::query()->whereKey($this->registration->getKey())->update(['informed_of' => json_encode($this->details())]);
    }

    /**
     * The time and place as they are now.
     *
     * @return array<string, mixed>
     */
    protected function details(): array
    {
        $event = $this->registration->event;

        return [
            'starts_at' => $event->starts_at->toDateTimeString(),
            'ends_at' => $event->ends_at?->toDateTimeString(),
            'location_id' => $event->location_id,
        ];
    }

    /**
     * The email did not go out, so let the hourly run send a reminder.
     */
    public function failed(): void
    {
        Registration::query()->whereKey($this->registration->getKey())->update(['reminded_for' => null]);
    }

    /**
     * False once the seat is cancelled, the person is suspended, or the event
     * is unpublished, called off or started.
     */
    protected function isStillWanted(): bool
    {
        $event = $this->registration->event;

        return ($this->needsSeat() ? $this->registration->state->holdsSeat() : $this->registration->state->wantsReminder())
            && ! $this->registration->user->isSuspended()
            && $event->isExpected();
    }

    /** Most of these emails say "you have a seat", so they are wrong for a "maybe". */
    protected function needsSeat(): bool
    {
        return true;
    }

    /**
     * Record that this person knows about the event's current start time.
     * False when it is too early to remind them or they already know.
     */
    protected function claimReminder(): bool
    {
        $event = $this->registration->event;

        return $event->startsWithinReminderWindow() && Registration::query()
            ->whereKey($this->registration->getKey())
            ->where(fn ($query) => $query->whereNull('reminded_for')->orWhere('reminded_for', '!=', $event->starts_at))
            ->update(['reminded_for' => $event->starts_at]) === 1;
    }

    /** Off when there is nothing yet to put in a calendar. */
    protected function attachesCalendar(): bool
    {
        return true;
    }

    protected function closing(): string
    {
        $event = $this->registration->event;

        return match (true) {
            $event->asksWhoIsGoing() || ! $this->registration->state->holdsSeat() => 'Plans changed? Update your answer on the event page.',
            $event->capacity === null => "Can't make it? Please cancel on the event page so we know how many to expect.",
            default => "Can't make it? Please cancel on the event page so someone else can have your seat.",
        };
    }

    public function toMail(User $notifiable): MailMessage
    {
        $event = $this->registration->event;
        $showDetails = $event->detailsVisibleTo($notifiable);
        $location = $event->locationVisibleTo($notifiable) ? $event->location : null;

        $times = EventTimes::for($event, $notifiable);
        $when = "{$times->day()}, {$times->hours()}";

        if ($communityStart = $times->communityStart()) {
            $when .= " (community time: {$communityStart})";
        }

        $message = (new MailMessage)
            ->subject($this->subject())
            ->greeting("Hi {$notifiable->name},")
            ->line($this->intro());

        $message->line("**When:** {$when}");

        if ($location) {
            $address = $location->mapUrl() ? "[{$location->address}]({$location->mapUrl()})" : null;
            $message->line('**Where:** '.collect([$location->name, $address])->filter()->join(', '));
        }

        if ($showDetails && $event->stream_url) {
            $message->line("**Live stream:** [Watch online]({$event->stream_url})");
        }

        if ($event->price_cents > 0 && ! $this->registration->paid_at && $this->registration->state->holdsSeat() && ! $event->isCancelled()) {
            $message->line("Payment of {$event->priceLabel()} is due before the event.");
        }

        if ($this->attachesCalendar()) {
            $message->attachData(EventCalendar::for($event, $notifiable), EventCalendar::filename($event), ['mime' => 'text/calendar']);
        }

        return $message
            ->action('View the event', route('events.show', $event))
            ->line($this->closing());
    }
}
