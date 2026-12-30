<?php

namespace Tests\Feature;

use App\Filament\Member\Auth\EditProfile;
use App\Filament\Member\Widgets\EventReservations;
use App\Models\Event;
use App\Models\Registration;
use App\Models\User;
use App\Notifications\EventReminder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class MemberTimezoneTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // What Laravel does at boot with APP_TIMEZONE=America/New_York.
        config(['app.timezone' => 'America/New_York']);
        date_default_timezone_set('America/New_York');
        $this->travelTo('2027-01-14 12:00:00');
    }

    protected function tearDown(): void
    {
        date_default_timezone_set('UTC');

        parent::tearDown();
    }

    public function test_a_member_chooses_a_time_zone_and_starts_on_the_communitys(): void
    {
        $this->actingAs($user = User::factory()->create());

        Livewire::test(EditProfile::class)
            ->assertFormSet(['timezone' => 'America/New_York'])
            ->fillForm(['timezone' => 'America/Los_Angeles'])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertSame('America/Los_Angeles', $user->fresh()->timezone);

        Livewire::test(EditProfile::class)
            ->fillForm(['timezone' => 'Mars/Olympus'])
            ->call('save')
            ->assertHasFormErrors(['timezone']);

        Livewire::test(EditProfile::class)
            ->fillForm(['timezone' => 'America/New_York'])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertNull($user->fresh()->timezone);
    }

    public function test_the_profile_saves_when_the_community_zone_is_an_unlisted_alias(): void
    {
        config(['app.timezone' => 'US/Eastern']);
        $this->actingAs($user = User::factory()->create());

        Livewire::test(EditProfile::class)->call('save')->assertHasNoFormErrors();
        $this->assertNull($user->fresh()->timezone);
    }

    public function test_event_times_follow_the_member_and_name_the_community_time(): void
    {
        $event = Event::factory()->create(['starts_at' => '2027-01-14 18:30:00', 'ends_at' => '2027-01-14 20:30:00']);

        $this->get('/events')->assertSee('Thu, Jan 14 · 6:30 PM EST');
        $this->get(route('events.show', $event))->assertSee('6:30 PM – 8:30 PM EST')->assertDontSee('Community time');

        $this->actingAs($member = User::factory()->create(['timezone' => 'Europe/London']));
        Registration::factory()->for($event)->for($member)->create();

        $this->get('/events')->assertSee('Thu, Jan 14 · 11:30 PM GMT');
        $this->get(route('events.show', $event))
            ->assertSee('11:30 PM – Friday, January 15, 1:30 AM GMT')
            ->assertSee('Community time: Thu, Jan 14 · 6:30 PM EST');
        Livewire::test(EventReservations::class)->assertSee('Thu, Jan 14 · 11:30 PM GMT');
    }

    public function test_the_reminder_uses_the_members_clock_and_calendar(): void
    {
        // Tonight in New York is already tomorrow in Tokyo.
        $event = Event::factory()->create(['starts_at' => '2027-01-14 18:30:00', 'ends_at' => null]);
        $member = User::factory()->create(['timezone' => 'Asia/Tokyo']);

        $this->travelTo('2027-01-14 08:00:00');
        $mail = (new EventReminder(Registration::factory()->for($event)->for($member)->create()))->toMail($member);

        $this->assertStringEndsWith('is tomorrow', $mail->subject);
        $this->assertStringContainsString(
            'Friday, January 15, 2027, 8:30 AM JST (community time: Thu, Jan 14 · 6:30 PM EST)',
            implode("\n", $mail->introLines),
        );
    }
}
