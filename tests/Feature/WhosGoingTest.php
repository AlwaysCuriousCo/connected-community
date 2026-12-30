<?php

namespace Tests\Feature;

use App\Enums\Feature;
use App\Livewire\EventRegistration;
use App\Models\Event;
use App\Models\Registration;
use App\Models\User;
use App\Notifications\EventReminder;
use App\States\Registration\Attended;
use App\States\Registration\Confirmed;
use App\States\Registration\Maybe;
use App\States\Registration\Waitlisted;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class WhosGoingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['community.membership' => 'account']);
        Feature::Attendees->switch(true);
    }

    public function test_members_see_names_only_of_people_in_the_directory(): void
    {
        $event = Event::factory()->create();
        $listed = User::factory()->create(['name' => 'Lena Listed', 'directory_visible' => true]);
        $private = User::factory()->create(['name' => 'Pat Private']);
        $event->register($listed);
        $event->register($private);

        $this->actingAs(User::factory()->create())->get(route('events.show', $event))
            ->assertSee(['Lena Listed', 'and 1 other'])
            ->assertDontSee('Pat Private');

        auth()->logout();
        $this->get(route('events.show', $event))->assertDontSee(['Lena Listed', 'and 1 other']);

        Feature::Attendees->switch(false);
        $this->actingAs($private)->get(route('events.show', $event))->assertDontSee('Lena Listed');
    }

    public function test_drop_in_events_take_going_or_maybe_and_remind_both(): void
    {
        Notification::fake();
        $event = Event::factory()->create(['registration_open' => false, 'starts_at' => now()->addHours(20)]);
        $sure = User::factory()->create();
        $unsure = User::factory()->create();

        Livewire::actingAs($sure)->test(EventRegistration::class, ['event' => $event])->call('rsvp', true)->call('rsvp', false);
        Livewire::actingAs($unsure)->test(EventRegistration::class, ['event' => $event])->call('rsvp', true)->assertHasNoErrors();

        $this->assertTrue($event->registrations()->whereBelongsTo($sure)->sole()->state->equals(Confirmed::class));
        $this->assertTrue($event->registrations()->whereBelongsTo($unsure)->sole()->state->equals(Maybe::class));
        Notification::assertNothingSent();

        $this->artisan('events:send-reminders');
        Notification::assertSentTimes(EventReminder::class, 2);
    }

    public function test_changing_your_mind_about_a_drop_in_event_does_not_move_the_old_waitlist(): void
    {
        Notification::fake();
        $event = Event::factory()->withCapacity(1)->create();
        $registration = $event->register(User::factory()->create());
        $waiting = $event->register(User::factory()->create());
        Event::query()->whereKey($event)->update(['capacity' => null, 'registration_open' => false]);

        $registration->fresh()->cancel();

        $this->assertTrue($waiting->fresh()->state->equals(Waitlisted::class));
    }

    public function test_going_is_refused_where_registration_or_membership_is_needed(): void
    {
        $user = User::factory()->unverified()->create();

        foreach ([Event::factory()->create(), Event::factory()->membersOnly()->create(['registration_open' => false])] as $event) {
            try {
                $event->rsvp($user);
                $this->fail('Expected a refusal.');
            } catch (DomainException) {
                $this->assertSame(0, $event->registrations()->count());
            }
        }
    }

    public function test_answers_from_when_the_event_took_registrations_do_not_break_it(): void
    {
        $event = Event::factory()->create(['registration_open' => false]);
        $waitlisted = Registration::factory()->for($event)->create(['state' => Waitlisted::class]);
        $attended = Registration::factory()->for($event)->create(['state' => Attended::class]);

        $this->assertTrue($event->rsvp($waitlisted->user, maybe: true)->state->equals(Maybe::class));
        $this->assertTrue($event->rsvp($attended->user, maybe: true)->state->equals(Attended::class));
    }

    public function test_a_maybe_can_still_register_once_the_event_takes_registrations(): void
    {
        $registration = Registration::factory()->create(['state' => Maybe::class]);

        $this->assertSame($registration->id, $registration->event->register($registration->user)->id);
        $this->assertTrue($registration->fresh()->state->equals(Confirmed::class));
    }
}
