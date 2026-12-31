<?php

namespace App\Notifications\Concerns;

use App\Models\Event;
use App\Models\User;
use App\Support\EventTimes;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * The time and place of an event in an email, as far as the reader may see them.
 */
trait DescribesEvent
{
    protected function describe(Event $event, MailMessage $message, User $notifiable): MailMessage
    {
        $location = $event->locationVisibleTo($notifiable) ? $event->location : null;
        $times = EventTimes::for($event, $notifiable);
        $when = "{$times->day()}, {$times->hours()}";

        if ($communityStart = $times->communityStart()) {
            $when .= " (community time: {$communityStart})";
        }

        $message->line("**When:** {$when}");

        if ($location) {
            $address = $location->mapUrl() ? "[{$location->address}]({$location->mapUrl()})" : null;
            $message->line('**Where:** '.collect([$location->name, $address])->filter()->join(', '));
        }

        return $message;
    }

    /**
     * The time and place as they are now, to compare with later.
     *
     * @return array<string, mixed>
     */
    protected function detailsOf(Event $event): array
    {
        return [
            'starts_at' => $event->starts_at->toDateTimeString(),
            'ends_at' => $event->ends_at?->toDateTimeString(),
            'location_id' => $event->location_id,
        ];
    }
}
