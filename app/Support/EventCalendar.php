<?php

namespace App\Support;

use App\Models\Event;
use App\Models\User;
use Carbon\CarbonInterface;

/**
 * An event as an iCalendar (.ics) file, for the event page and event emails.
 */
class EventCalendar
{
    /**
     * The address and stream link are left out unless this user may see them.
     */
    public static function for(Event $event, ?User $user): string
    {
        $url = route('events.show', $event);
        $showDetails = $event->detailsVisibleTo($user);

        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//'.static::escape(config('app.name')).'//Events//EN',
            'METHOD:PUBLISH',
            'BEGIN:VEVENT',
            // The same UID every time, so a later file updates the entry instead of adding a second one.
            'UID:event-'.$event->getKey().'@'.parse_url(config('app.url'), PHP_URL_HOST),
            'DTSTAMP:'.static::utc($event->updated_at ?? now()),
            'DTSTART:'.static::utc($event->starts_at),
            $event->ends_at ? 'DTEND:'.static::utc($event->ends_at) : null,
            // Calendars only replace an entry with one that has a higher number.
            'SEQUENCE:'.max(0, (int) $event->created_at?->diffInSeconds($event->updated_at)),
            $event->isCancelled() ? 'STATUS:CANCELLED' : null,
            'SUMMARY:'.static::escape($event->title),
            $event->locationVisibleTo($user)
                ? 'LOCATION:'.static::escape(collect([$event->location->name, $event->location->address])->filter()->join(', '))
                : null,
            'DESCRIPTION:'.static::escape(collect([
                $showDetails ? $event->summary : null,
                $showDetails && $event->stream_url ? 'Live stream: '.$event->stream_url : null,
                $url,
            ])->filter()->join("\n\n")),
            'URL:'.$url,
            'END:VEVENT',
            'END:VCALENDAR',
        ];

        return collect($lines)->filter()->map(static::fold(...))->join("\r\n")."\r\n";
    }

    public static function filename(Event $event): string
    {
        return $event->slug.'.ics';
    }

    /**
     * UTC needs no time zone definition in the file; calendars show it in local time.
     */
    protected static function utc(CarbonInterface $date): string
    {
        return $date->copy()->utc()->format('Ymd\THis\Z');
    }

    protected static function escape(string $text): string
    {
        return str_replace(
            ['\\', ';', ',', "\r\n", "\n", "\r"],
            ['\\\\', '\;', '\,', '\n', '\n', '\n'],
            $text,
        );
    }

    /**
     * The format allows 75 bytes per line; longer ones continue after a space.
     */
    protected static function fold(string $line): string
    {
        $folded = [];

        while (strlen($line) > 74) {
            $chunk = mb_strcut($line, 0, 74, 'UTF-8');
            $folded[] = $chunk;
            $line = substr($line, strlen($chunk));
        }

        return implode("\r\n ", [...$folded, $line]);
    }
}
