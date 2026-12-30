<?php

namespace App\Support;

use App\Models\Event;
use App\Models\User;
use Carbon\CarbonInterface;

/**
 * An event's start and end as one person reads them: in the time zone from
 * their profile, or the community's for guests. Display only. Whether an event
 * has started is decided on the model's own dates.
 */
final readonly class EventTimes
{
    public CarbonInterface $start;

    public ?CarbonInterface $end;

    private function __construct(private Event $event, string $timezone)
    {
        $this->start = $event->starts_at->copy()->setTimezone($timezone);
        $this->end = $event->ends_at?->copy()->setTimezone($timezone);
    }

    public static function for(Event $event, ?User $viewer): self
    {
        return new self($event, $viewer?->displayTimezone() ?? config('app.timezone'));
    }

    /** Thursday, January 14, 2027 */
    public function day(): string
    {
        return $this->start->format('l, F j, Y');
    }

    /** 6:30 PM – 8:30 PM EST, naming the last day if it is a different one */
    public function hours(): string
    {
        if ($this->end === null) {
            return $this->start->format('g:i A T');
        }

        return $this->start->format('g:i A').' – '
            .$this->end->format($this->end->isSameDay($this->start) ? 'g:i A T' : 'l, F j, g:i A T');
    }

    /** Thu, Jan 14 · 6:30 PM EST */
    public function short(): string
    {
        return $this->start->format('D, M j · g:i A T');
    }

    /**
     * The start on the community's own clock, for anyone whose clock reads
     * differently, so nobody turns up at the venue at the wrong hour.
     */
    public function communityStart(): ?string
    {
        $community = self::for($this->event, null);

        return $community->start->utcOffset() === $this->start->utcOffset() ? null : $community->short();
    }
}
