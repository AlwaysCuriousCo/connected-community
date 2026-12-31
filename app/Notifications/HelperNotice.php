<?php

namespace App\Notifications;

use App\Enums\Feature;
use App\Models\Event;
use App\Models\HelpOffer;
use App\Models\User;
use App\Notifications\Concerns\DescribesEvent;
use App\Support\EventCalendar;
use App\Support\EventTimes;
use App\Support\MailText;
use App\Support\WebPush;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Cache;

/**
 * To somebody who helps at an event: that they do, that it is almost time,
 * or that something changed. One email names everything they do there.
 *
 * Part of having said yes, so like the emails about a seat it is not a topic
 * people switch off.
 */
class HelperNotice extends Notification implements ShouldQueue
{
    use DescribesEvent, Queueable;

    public const CONFIRMED = 'confirmed';

    public const REMINDER = 'reminder';

    public const CHANGED = 'changed';

    public const CANCELLED = 'cancelled';

    public bool $deleteWhenMissingModels = true;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [60, 600];

    /** @var array<string, mixed> */
    public array $after;

    /**
     * @param  array<string, mixed>  $before  the time and place until now, for a change
     */
    public function __construct(public Event $event, public string $about, public array $before = [])
    {
        $this->afterCommit();
        $this->after = $this->detailsOf($event);

        // Several saves in a row are one change.
        if ($about === self::CHANGED && $event->starts_at->gt(now()->addHour())) {
            $this->delay(now()->addMinutes(5));
        }
    }

    /**
     * @return array<int, string>
     */
    public function via(User $notifiable): array
    {
        return ['mail'];
    }

    public function shouldSend(User $notifiable, string $channel): bool
    {
        $offers = $this->offersOf($notifiable)->get();

        if (! Feature::HelpWanted->enabled() || $offers->isEmpty() || $notifiable->isSuspended()) {
            return false;
        }

        $known = $offers->whereNotNull('informed_of')->first()->informed_of ?? $this->before;

        return match ($this->about) {
            self::CANCELLED => $this->event->isCancelled() && $this->event->starts_at->isFuture(),
            self::CHANGED => $this->event->isExpected() && $this->detailsOf($this->event) == $this->after && $known != $this->after,
            // Once for each start time, also when the hourly run queued it twice.
            self::REMINDER => $this->event->isExpected()
                && $this->isAlmostTime()
                && $offers->contains(fn (HelpOffer $offer): bool => $offer->reminded_for?->equalTo($this->event->starts_at) !== true)
                // Two workers at the same moment. Shorter than the wait before another try.
                && Cache::add("helper-reminder:{$this->event->getKey()}:{$notifiable->getKey()}", true, 50),
            // Once, however often it was queued. A job taken later has not been told about yet.
            default => $this->event->isExpected() && $offers->contains(fn (HelpOffer $offer): bool => $offer->informed_of === null),
        };
    }

    /** Remember what they were told. This close to the start, any of these is the reminder too. */
    public function afterSending(User $notifiable, string $channel, mixed $response): void
    {
        $this->offersOf($notifiable)->get()->each->update([
            'informed_of' => $this->detailsOf($this->event),
            ...($this->isAlmostTime() ? ['reminded_for' => $this->event->starts_at] : []),
        ]);

        if ($this->about !== self::CONFIRMED) {
            WebPush::send($notifiable, $this->toMail($notifiable)->subject, EventTimes::for($this->event, $notifiable)->short(), route('events.show', $this->event).'#help');
        }
    }

    public function toMail(User $notifiable): MailMessage
    {
        [$subject, $intro, $closing] = match ($this->about) {
            self::REMINDER => ["Can we still count on you? {$this->event->title}", 'It is almost time. This is what you said you would do:', "Can't make it after all? Please say so on the event page, so somebody else can step in."],
            self::CHANGED => ["New time or place: {$this->event->title}", 'The time or place changed. These are the details as they are now, and this is what you said you would do:', "Can't make it then? Please say so on the event page, so somebody else can step in."],
            self::CANCELLED => ["Cancelled: {$this->event->title}", 'The event is cancelled, so you do not need to do this any more. Thank you for offering:', 'Open the attached file to take it off your calendar.'],
            default => ["You are helping at {$this->event->title}", 'Thank you! This is what you will do:', "Can't make it after all? Please say so on the event page, so somebody else can step in."],
        };

        $message = (new MailMessage)
            ->subject($subject)
            ->greeting("Hi {$notifiable->name},")
            ->line($intro)
            ->line(MailText::html('<ul>'.$this->offersOf($notifiable)->with('slot')->get()
                ->map(fn (HelpOffer $offer): string => '<li><strong>'.e($offer->slot->title).'</strong>'.($offer->slot->note ? '<br>'.nl2br(e($offer->slot->note)) : '').'</li>')
                ->implode('').'</ul>'));

        if ($this->about === self::CANCELLED && filled($this->event->cancellation_note)) {
            $message->line(MailText::plain($this->event->cancellation_note));
        }

        return $this->describe($this->event, $message, $notifiable)
            ->attachData(EventCalendar::for($this->event, $notifiable), EventCalendar::filename($this->event), ['mime' => 'text/calendar'])
            ->action('View the event', route('events.show', $this->event).'#help')
            ->line($closing);
    }

    private function isAlmostTime(): bool
    {
        return $this->event->starts_at->lte(now()->addHours(Event::HELP_REMINDER_HOURS));
    }

    /** @return Builder<HelpOffer> */
    private function offersOf(User $user): Builder
    {
        return HelpOffer::query()->whereBelongsTo($user)->whereRelation('slot', 'event_id', $this->event->getKey())->orderBy('id');
    }
}
