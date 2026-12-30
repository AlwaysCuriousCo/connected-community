<?php

namespace App\Notifications;

use App\Models\Registration;
use App\Models\User;
use App\States\Registration\Cancelled;
use App\States\Registration\Waitlisted;

/**
 * The time or place is different from what this person was told. Waits a few
 * minutes, so several saves in a row send one email, about the last of them.
 */
class EventChanged extends RegistrationNotification
{
    public const DETAILS = ['starts_at', 'ends_at', 'location_id'];

    private const WAIT_MINUTES = 5;

    /** Outside the last day there is no reminder to fall back on, so try again. */
    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [60, 600];

    /** @var array<string, mixed> */
    public array $after;

    /**
     * @param  array<string, mixed>  $before
     */
    public function __construct(Registration $registration, public array $before)
    {
        parent::__construct($registration);

        $this->after = $this->details();
        // No waiting when it starts so soon that the news could come too late.
        $this->delay($registration->event->starts_at->gt(now()->addHour()) ? now()->addMinutes(self::WAIT_MINUTES) : null);
    }

    /**
     * Skipped when the event changed again, because a newer notice is on its
     * way, or when this person already knows the details as they are now.
     */
    public function shouldSend(User $notifiable, string $channel): bool
    {
        return ! $this->registration->state->equals(Cancelled::class)
            && ! $notifiable->isSuspended()
            && $this->isStillUseful()
            && $this->details() == $this->after
            && $this->known() != $this->after;
    }

    /** This close to the start it is also the reminder, but only once it has gone out. */
    public function afterSending(User $notifiable, string $channel, mixed $response): void
    {
        parent::afterSending($notifiable, $channel, $response);

        if ($this->registration->state->wantsReminder()) {
            $this->claimReminder();
        }
    }

    /** Nothing was claimed before sending, and a reminder that already went out still counts. */
    public function failed(): void {}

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
        $placeChanged = $this->known()['location_id'] != $this->after['location_id'];

        return match (true) {
            $this->timeChanged() && $placeChanged => 'time and place',
            $placeChanged => 'place',
            default => 'time',
        };
    }

    private function timeChanged(): bool
    {
        return $this->known()['starts_at'] != $this->after['starts_at'] || $this->known()['ends_at'] != $this->after['ends_at'];
    }

    /**
     * What this person was last told, or how it was before the change for
     * people who signed up before that was kept.
     *
     * @return array<string, mixed>
     */
    private function known(): array
    {
        return $this->registration->informed_of ?? $this->before;
    }
}
