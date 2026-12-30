<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class CommunityTimezoneTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        date_default_timezone_set('UTC');

        parent::tearDown();
    }

    public function test_an_evening_event_stays_open_until_it_starts_in_the_communitys_time(): void
    {
        // What Laravel does at boot with APP_TIMEZONE=America/New_York.
        config(['app.timezone' => 'America/New_York']);
        date_default_timezone_set('America/New_York');
        $event = Event::factory()->create(['title' => 'Guild Meeting', 'starts_at' => '2027-01-14 18:30:00']);

        // 6:00 PM Eastern, which is already 11:00 PM UTC.
        $this->travelTo(Carbon::parse('2027-01-14 23:00:00', 'UTC')->setTimezone('America/New_York'));

        $this->get('/events')->assertOk()->assertSee('Guild Meeting')->assertSee('6:30 PM');
        $this->assertNull($event->fresh()->ineligibilityReason(User::factory()->create()));

        $this->travel(31)->minutes();
        $this->get('/events')->assertOk()->assertDontSee('Guild Meeting');
        $this->assertNotNull($event->fresh()->ineligibilityReason(User::factory()->create()));
    }

    public function test_the_time_zone_comes_from_the_environment(): void
    {
        $previous = $_SERVER['APP_TIMEZONE'] ?? null;
        $_SERVER['APP_TIMEZONE'] = 'America/New_York';

        try {
            $this->assertSame('America/New_York', (require config_path('app.php'))['timezone']);
        } finally {
            $_SERVER['APP_TIMEZONE'] = $previous;
        }
    }
}
