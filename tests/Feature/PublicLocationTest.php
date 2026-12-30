<?php

namespace Tests\Feature;

use App\Enums\LocationDetail;
use App\Models\Event;
use App\Models\Location;
use App\Models\Membership;
use App\Models\User;
use App\States\Registration\Confirmed;
use App\States\Registration\Waitlisted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicLocationTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_public_location_lists_only_its_own_upcoming_published_events(): void
    {
        $barn = Location::factory()->public()->create(['name' => 'Guild Barn', 'address' => '12 Mill Lane', 'notes' => 'Door code 4411']);
        Event::factory()->for($barn)->create(['title' => 'Bowl Turning']);
        Event::factory()->for($barn)->draft()->create(['title' => 'Draft Class']);
        Event::factory()->for($barn)->create(['title' => 'Last Month', 'starts_at' => now()->subMonth()]);
        Event::factory()->create(['title' => 'Somewhere Else']);

        $this->get('/locations/guild-barn')
            ->assertOk()
            ->assertSee('Guild Barn')
            ->assertSee('https://www.google.com/maps/search/?api=1&query=12+Mill+Lane')
            ->assertSee('Bowl Turning')
            ->assertDontSee('Draft Class')
            ->assertDontSee('Last Month')
            ->assertDontSee('Somewhere Else')
            ->assertDontSee('4411');
    }

    public function test_locations_are_private_until_made_public(): void
    {
        $location = Location::factory()->create();
        $event = Event::factory()->for($location)->create();
        $url = route('locations.show', $location);

        $this->get($url)->assertNotFound();
        $this->get(route('events.show', $event))->assertOk()->assertDontSee($url);

        $location->update(['is_public' => true]);

        $this->get($url)->assertOk();
        $this->get(route('events.show', $event))->assertOk()->assertSee($url);
    }

    public function test_members_only_events_are_listed_only_for_those_who_may_know_where_they_are(): void
    {
        $location = Location::factory()->public()->create();
        $event = Event::factory()->for($location)->membersOnly()->create(['title' => 'Shop Night']);
        $url = route('locations.show', $location);
        $seated = User::factory()->create();
        $event->registrations()->forceCreate(['user_id' => $seated->id, 'state' => Confirmed::class]);
        $waiting = User::factory()->create();
        $event->registrations()->forceCreate(['user_id' => $waiting->id, 'state' => Waitlisted::class]);

        $this->get($url)->assertOk()->assertDontSee('Shop Night');
        $this->get(route('events.show', $event))->assertOk()->assertDontSee($url);
        $this->actingAs($waiting)->get($url)->assertOk()->assertDontSee('Shop Night');
        $this->actingAs($seated)->get($url)->assertOk()->assertSee('Shop Night');
        $this->actingAs(Membership::factory()->create()->user)->get($url)->assertOk()->assertSee('Shop Night');
    }

    public function test_contact_details_show_only_when_chosen(): void
    {
        $location = Location::factory()->public()->create([
            'description' => 'Lathe room and bench room',
            'links' => [['type' => 'facebook', 'url' => 'https://facebook.com/guildbarn']],
            'contact_phone' => '(555) 010-0123',
            'contact_email' => 'barn@example.com',
        ]);
        $url = route('locations.show', $location);
        $details = ['Lathe room and bench room', 'https://facebook.com/guildbarn', '(555) 010-0123', 'barn@example.com'];

        $this->get($url)->assertOk()->assertDontSee($details);

        $location->update(['public_details' => LocationDetail::cases()]);
        $this->get($url)->assertOk()->assertSee([...$details, 'tel:5550100123', 'mailto:barn@example.com']);
    }

    public function test_page_addresses_are_unique_and_survive_a_rename(): void
    {
        $first = Location::factory()->create(['name' => 'Guild Barn']);
        $second = Location::factory()->create(['name' => 'Guild Barn']);
        $first->update(['name' => 'Old Barn']);

        $this->assertSame('guild-barn', $first->slug);
        $this->assertSame('guild-barn-2', $second->slug);
    }
}
