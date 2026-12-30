<?php

namespace App\Support;

use App\Models\Event;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * One month of a calendar in whole weeks from Sunday, with events on the days
 * the viewer's own clock puts them.
 */
final readonly class EventMonth
{
    public CarbonImmutable $start;

    private function __construct(CarbonImmutable $start, private ?User $viewer)
    {
        $this->start = $start;
    }

    /**
     * @param  ?string  $month  Such as 2027-01. Anything else is the current month.
     */
    public static function for(?string $month, ?User $viewer): self
    {
        $timezone = $viewer?->displayTimezone() ?? config('app.timezone');

        return new self(
            preg_match('/^[12]\d{3}-(0[1-9]|1[0-2])$/D', $month ?? '')
                ? CarbonImmutable::parse("{$month}-01", $timezone)
                : CarbonImmutable::now($timezone)->startOfMonth(),
            $viewer,
        );
    }

    public function label(): string
    {
        return $this->start->format('F Y');
    }

    public function previous(): string
    {
        return $this->start->subMonth()->format('Y-m');
    }

    public function next(): string
    {
        return $this->start->addMonth()->format('Y-m');
    }

    /** America/New York */
    public function timezone(): string
    {
        return str_replace('_', ' ', $this->start->timezoneName);
    }

    /**
     * Limit a query to events on any day shown, in order. The database holds
     * times on the community's clock.
     *
     * @param  Builder<Event>  $query
     */
    public function constrain(Builder $query): void
    {
        $from = $this->firstDay()->setTimezone(config('app.timezone'));
        $until = $this->lastDay()->addDay()->setTimezone(config('app.timezone'));

        $query
            ->where('starts_at', '<', $until)
            ->where(fn (Builder $query) => $query->where('starts_at', '>=', $from)->orWhere('ends_at', '>', $from))
            ->orderBy('starts_at');
    }

    /**
     * Every day shown, including the ends of the months either side.
     *
     * @param  iterable<Event>  $events
     * @return list<array{date: CarbonImmutable, inMonth: bool, events: list<Event>}>
     */
    public function days(iterable $events): array
    {
        $byDate = [];

        foreach ($events as $event) {
            foreach ($this->datesOf($event) as $date) {
                $byDate[$date][] = $event;
            }
        }

        $days = [];

        for ($date = $this->firstDay(); $date <= $this->lastDay(); $date = $date->addDay()) {
            $days[] = [
                'date' => $date,
                'inMonth' => $date->isSameMonth($this->start),
                'events' => $byDate[$date->toDateString()] ?? [],
            ];
        }

        return $days;
    }

    /**
     * An event of a day or longer is on each of its days. A shorter one is
     * only on the day it starts, even when it runs past midnight.
     *
     * @return list<string>
     */
    private function datesOf(Event $event): array
    {
        $times = EventTimes::for($event, $this->viewer);
        $dates = [$times->start->toDateString()];

        if ($times->end === null || $times->start->diffInHours($times->end) < 24) {
            return $dates;
        }

        // From the first day shown, so an event with a far-off date stays cheap.
        $date = $times->start->toImmutable()->startOfDay()->addDay()->max($this->firstDay());

        for (; $date < $times->end && $date <= $this->lastDay(); $date = $date->addDay()) {
            $dates[] = $date->toDateString();
        }

        return $dates;
    }

    private function firstDay(): CarbonImmutable
    {
        return $this->start->startOfWeek(CarbonImmutable::SUNDAY);
    }

    private function lastDay(): CarbonImmutable
    {
        return $this->start->endOfMonth()->endOfWeek(CarbonImmutable::SATURDAY)->startOfDay();
    }
}
