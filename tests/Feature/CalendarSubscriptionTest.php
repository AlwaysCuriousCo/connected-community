<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Location;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CalendarSubscriptionTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_feed_has_every_published_event_with_only_the_details_its_owner_may_see(): void
    {
        config(['community.membership' => 'account']);
        Event::factory()->create(['title' => 'Bench Night']);
        Event::factory()->draft()->create(['title' => 'Secret Plan']);
        Event::factory()->create(['title' => 'Snowed Off'])->cancel();
        Event::factory()->membersOnly()->for(Location::factory()->state(['address' => '9 Hidden Ln']))->create();
        $member = User::factory()->create();

        $feed = $this->get($member->calendarUrl())
            ->assertOk()
            ->assertHeader('Content-Type', 'text/calendar; charset=utf-8')
            ->assertSee(['SUMMARY:Bench Night', 'STATUS:CANCELLED', '9 Hidden Ln'], false)
            ->assertDontSee('Secret Plan')
            ->getContent();
        $this->assertSame(1, substr_count($feed, 'BEGIN:VCALENDAR'));
        $this->assertSame(3, substr_count($feed, 'BEGIN:VEVENT'));

        // Dues mode: this account no longer counts as a member.
        config(['community.membership' => 'paid']);
        $this->get($member->calendarUrl())->assertOk()->assertDontSee('9 Hidden Ln');
    }

    public function test_only_the_proven_owner_of_the_address_has_a_calendar(): void
    {
        $user = User::factory()->unverified()->create();
        $this->actingAs($user)->get(route('events.subscribe'))->assertRedirect(route('filament.member.auth.email-verification.prompt'));

        $old = $user->calendarUrl();
        $user->confirmEmailOwnership();
        $this->flushSession();
        auth()->forgetUser();
        $this->get($old)->assertNotFound();
    }

    public function test_an_address_stops_when_it_is_replaced_or_its_owner_is_suspended(): void
    {
        $member = User::factory()->create();
        $old = $member->calendarUrl();
        $this->get(route('events.subscribe'))->assertRedirect();

        $this->actingAs($member)->get(route('events.subscribe'))->assertOk()->assertSee($old);
        $this->post(route('events.subscribe'))->assertRedirect(route('events.subscribe'));
        $new = $member->fresh()->calendarUrl();

        $this->get($old)->assertNotFound();
        $this->get($new)->assertOk();

        $member->suspend();
        auth()->logout();
        $this->get($new)->assertNotFound();
    }
}
