<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Location;
use App\Models\Membership;
use App\Models\Registration;
use App\Models\User;
use App\Notifications\EventCancelled;
use App\States\Registration\Confirmed;
use App\States\Registration\Waitlisted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class EventDetailsVisibilityTest extends TestCase
{
    use RefreshDatabase;

    private const SECRETS = ['Hidden Barn', '12 Secret Lane', 'Secret+Lane', 'stream.example.com', 'Bring your chisels', 'Park behind the shed'];

    private function membersOnlyEvent(): Event
    {
        return Event::factory()->membersOnly()->create([
            'title' => 'Shop Night',
            'summary' => 'Bring your chisels',
            'body' => '<p>Park behind the shed</p>',
            'location_id' => Location::factory()->create(['name' => 'Hidden Barn', 'address' => '12 Secret Lane'])->id,
            'stream_url' => 'https://stream.example.com/live',
        ]);
    }

    private function member(): User
    {
        return Membership::factory()->create()->user;
    }

    /**
     * @return array<string, array{string}>
     */
    public static function publicPages(): array
    {
        return ['home' => ['/'], 'events index' => ['/events'], 'event page' => ['/events/shop-night']];
    }

    #[DataProvider('publicPages')]
    public function test_guests_only_get_the_title_and_date_of_a_members_only_event(string $url): void
    {
        $event = $this->membersOnlyEvent();
        $event->update(['slug' => 'shop-night']);

        $response = $this->get($url)
            ->assertOk()
            ->assertSee('Shop Night')
            ->assertSee($event->starts_at->format('g:i A'))
            ->assertSee('Sign in to see the location');

        foreach (self::SECRETS as $secret) {
            $response->assertDontSee($secret, escape: false);
        }
    }

    public function test_only_people_who_see_the_details_read_why_a_members_only_event_was_cancelled(): void
    {
        $event = $this->membersOnlyEvent();
        $waiting = Registration::factory()->for($event)->create(['state' => Waitlisted::class]);
        $event->cancel('The heater at the barn broke');

        $this->get(route('events.show', $event))->assertSee('This event is cancelled')->assertDontSee('heater');
        $this->assertStringNotContainsString('heater', (string) (new EventCancelled($waiting))->toMail($waiting->user)->render());
        $this->actingAs($this->member())->get(route('events.show', $event))->assertSee('heater');
    }

    public function test_members_see_everything_with_the_address_linked_to_a_map(): void
    {
        $this->actingAs($this->member())
            ->get(route('events.show', $this->membersOnlyEvent()))
            ->assertOk()
            ->assertSeeInOrder(['Bring your chisels', 'Park behind the shed', 'Hidden Barn', '12 Secret Lane', 'stream.example.com'])
            ->assertSee('https://www.google.com/maps/search/?api=1&query=12+Secret+Lane')
            ->assertDontSee('Sign in to see the location');
    }

    public function test_signed_in_non_members_are_not_told_to_sign_in(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('events.show', $this->membersOnlyEvent()))
            ->assertOk()
            ->assertSee('Shown to members')
            ->assertDontSee('Sign in to see the location')
            ->assertDontSee('12 Secret Lane');
    }

    public function test_without_dues_a_verified_account_is_enough_to_see_the_details(): void
    {
        config(['community.membership' => 'account']);
        $event = $this->membersOnlyEvent();

        $this->actingAs(User::factory()->unverified()->create())
            ->get(route('events.show', $event))
            ->assertSee('Verify your email address to see the location')
            ->assertDontSee('12 Secret Lane');

        $this->actingAs(User::factory()->create())
            ->get(route('events.show', $event))
            ->assertSee('12 Secret Lane');
    }

    public function test_a_seat_keeps_the_details_visible_after_a_membership_lapses(): void
    {
        $event = $this->membersOnlyEvent();
        $seated = User::factory()->create();
        $event->registrations()->forceCreate(['user_id' => $seated->id, 'state' => Confirmed::class]);
        $waiting = User::factory()->create();
        $event->registrations()->forceCreate(['user_id' => $waiting->id, 'state' => Waitlisted::class]);

        $this->assertTrue($event->detailsVisibleTo($seated));
        $this->assertFalse($event->detailsVisibleTo($waiting));
    }

    public function test_guests_see_the_details_of_open_events(): void
    {
        $event = $this->membersOnlyEvent();
        $event->update(['members_only' => false]);
        $event->location->update(['is_public' => true]);

        $this->get(route('events.show', $event))->assertOk()->assertSee('12 Secret Lane')->assertSee('stream.example.com');
        $this->get('/events')->assertOk()->assertSee('Hidden Barn');
    }

    public function test_a_private_location_is_hidden_from_guests_and_non_members_even_on_an_open_event(): void
    {
        $event = $this->membersOnlyEvent();
        $event->update(['members_only' => false]);
        $outsider = User::factory()->create();
        $seated = User::factory()->create();
        $event->registrations()->forceCreate(['user_id' => $seated->id, 'state' => Confirmed::class]);

        foreach ([null, $outsider] as $viewer) {
            $viewer && $this->actingAs($viewer);

            foreach (['/', '/events', route('events.show', $event), route('events.calendar', $event)] as $url) {
                $this->get($url)->assertOk()->assertSee('Shop Night')->assertDontSee(['Hidden Barn', '12 Secret Lane', 'Secret+Lane']);
            }
        }

        foreach ([$this->member(), $seated] as $viewer) {
            $this->actingAs($viewer)->get(route('events.show', $event))->assertSee('12 Secret Lane');
        }
    }

    public function test_locations_without_an_address_have_no_map_link(): void
    {
        $this->assertNull(Location::factory()->make(['address' => null])->mapUrl());
    }
}
