<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\User;
use App\Support\EventMonth;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EventMonthTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, list<string>> titles by date, days without events left out
     */
    private function calendar(string $month, ?string $timezone = null): array
    {
        $calendar = EventMonth::for($month, User::factory()->create(['timezone' => $timezone]));

        return collect($calendar->days(Event::query()->tap($calendar->constrain(...))->get()))
            ->filter(fn (array $day): bool => $day['events'] !== [])
            ->mapWithKeys(fn (array $day): array => [$day['date']->toDateString() => array_map(fn (Event $event): string => $event->title, $day['events'])])
            ->all();
    }

    public function test_events_are_on_the_day_the_viewers_clock_shows(): void
    {
        // The last moment of the grid for UTC, and past it further east.
        Event::factory()->create(['title' => 'Late', 'starts_at' => '2027-02-06 23:00']);
        // Before the grid for UTC, but its first day is further east.
        Event::factory()->create(['title' => 'Early', 'starts_at' => '2026-12-26 20:00']);

        $this->assertSame(['2027-02-06' => ['Late']], $this->calendar('2027-01'));
        $this->assertSame(['2026-12-27' => ['Early']], $this->calendar('2027-01', 'Asia/Tokyo'));
    }

    public function test_only_events_of_a_day_or_longer_repeat_on_each_day(): void
    {
        Event::factory()->create(['title' => 'Late night', 'starts_at' => '2027-01-08 22:00', 'ends_at' => '2027-01-09 01:00']);
        Event::factory()->create(['title' => 'Workshop', 'starts_at' => '2027-01-15 09:00', 'ends_at' => '2027-01-17 16:00']);
        Event::factory()->create(['title' => 'Exhibit', 'starts_at' => '2026-11-01 09:00', 'ends_at' => '2026-12-28 16:00']);

        $this->assertSame([
            '2026-12-27' => ['Exhibit'],
            '2026-12-28' => ['Exhibit'],
            '2027-01-08' => ['Late night'],
            '2027-01-15' => ['Workshop'],
            '2027-01-16' => ['Workshop'],
            '2027-01-17' => ['Workshop'],
        ], $this->calendar('2027-01'));
    }
}
