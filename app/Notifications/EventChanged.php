<?php

namespace App\Notifications;

use App\Models\Registration;
use App\Models\User;
use App\States\Registration\Cancelled;
use App\States\Registration\Waitlisted;
use Carbon\CarbonInterface;

/**
 * The time or place is different from what this person was told. Waits a few
 * minutes, so several saves in a row send one email, about the last of them.
 */
class EventChanged extends RegistrationNotification
{
    public const DETAILS = ['starts_at', 'ends_at', 'location_id'];

    private const WAIT_MINUTES = 5;

    /** @var array<string, mixed> */
    public array $after;

    public CarbonInterface $changedAt;

    /**
     * @param  array<string, mixed>  $before
     */
    public function __construct(Registration $registration, public array $before)
    {
        parent::__construct($registration);

        $this->after = $this->details();
        $this->changedAt = now();
        // No waiting when it starts so soon that the news could come too late.
        $this->delay($registration->event->starts_at->gt(now()->addHour()) ? now()->addMinutes(self::WAIT_MINUTES) : null);
    }

    /**
     * Skipped when the event changed again, because a newer notice is on its
     * way, or when another email already gave this person the new details.
     */
    public function shouldSend(User $notifiable, string $channel): bool
    {
        if ($this->registration->state->equals(Cancelled::class)
            || $notifiable->isSuspended()
            || ! $this->isStillUseful()
            || $this->registration->informed_at?->gt($this->changedAt)
            || $this->details() != $this->after) {
            return false;
        }

        if (! $this->registration->state->wantsReminder() || ! $this->registration->event->startsWithinReminderWindow()) {
            return true;
        }

        return $this->claimReminder() || ! $this->timeChanged();
    }

    /** Also shortly after the start, for people still on their way to the old time or place. */
    private function isStillUseful(): bool
    {
        $event = $this->registration->event;

        return ! $event->isCancelled()
            && $event->published_at?->isPast()
            && ($event->ends_at ?? $event->starts_at->copy()->addHour())->isFuture();
    }

    protected function subject(): string
    {
        return "New {$this->what()}: {$this->registration->event->title}";
    }

    protected function intro(): string
    {
        $intro = "**{$this->registration->event->title}** has a new {$this->what()}. Here are the details as they are now.";

        return $this->attachesCalendar() ? "{$intro} Open the attached file to update your calendar." : $intro;
    }

    protected function attachesCalendar(): bool
    {
        return ! $this->registration->state->equals(Waitlisted::class);
    }

    private function what(): string
    {
        $placeChanged = $this->before['location_id'] != $this->after['location_id'];

        return match (true) {
            $this->timeChanged() && $placeChanged => 'time and place',
            $placeChanged => 'place',
            default => 'time',
        };
    }

    private function timeChanged(): bool
    {
        return $this->before['starts_at'] != $this->after['starts_at'] || $this->before['ends_at'] != $this->after['ends_at'];
    }

    /**
     * @return array<string, mixed>
     */
    private function details(): array
    {
        $event = $this->registration->event;

        return [
            'starts_at' => $event->starts_at->toDateTimeString(),
            'ends_at' => $event->ends_at?->toDateTimeString(),
            'location_id' => $event->location_id,
        ];
    }
}
