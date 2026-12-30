<?php

namespace Tests\Feature;

use App\Enums\EventView;
use App\Enums\Feature;
use App\Filament\Member\Resources\Library\Pages\CreateSharedFile;
use App\Models\Event;
use App\Models\Registration;
use App\Models\User;
use App\Notifications\EventRecapInvite;
use App\Notifications\PresenterSlidesRequest;
use App\States\Registration\Attended;
use App\States\Registration\Cancelled;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class PastEventsTest extends TestCase
{
    use RefreshDatabase;

    public function test_past_events_have_their_own_list(): void
    {
        Event::factory()->create(['title' => 'Spring Turning', 'starts_at' => now()->subMonth()]);
        Event::factory()->create(['title' => 'Next Turning']);
        Event::factory()->draft()->create(['title' => 'Unannounced', 'starts_at' => now()->subWeek()]);
        Event::factory()->create(['title' => 'Snowed Off', 'starts_at' => now()->subWeek()])->forceFill(['cancelled_at' => now()->subWeeks(2)])->save();

        $this->get(route('events.past'))->assertSee('Spring Turning')->assertDontSee(['Next Turning', 'Unannounced', 'Snowed Off']);
        $this->get(route('events.index'))->assertSee('Next Turning')->assertDontSee('Spring Turning');

        EventView::Calendar->makeDefault();
        $this->get(route('events.past', ['view' => 'calendar']))->assertSee('Spring Turning')->assertSee(route('events.index', ['view' => 'cards']));
    }

    public function test_the_morning_after_people_who_came_are_invited_once(): void
    {
        Notification::fake();
        $this->travelTo('2027-01-13 18:30:00');
        $event = Event::factory()->create(['starts_at' => now(), 'presenter_id' => User::factory()]);
        $came = Registration::factory()->for($event)->create(['state' => Attended::class])->user;
        $missed = Registration::factory()->for($event)->create()->user;
        $cancelled = Registration::factory()->for($event)->create(['state' => Cancelled::class])->user;

        $this->travelTo('2027-01-14 09:05:00');
        $this->artisan('events:invite-recaps');
        Notification::assertNothingSent();

        Feature::EventRecaps->switch(true);
        $this->travelTo('2027-01-14 07:00:00');
        $this->artisan('events:invite-recaps');
        Notification::assertNothingSent();

        $this->travelTo('2027-01-14 09:05:00');
        $this->artisan('events:invite-recaps');
        $this->artisan('events:invite-recaps');

        Notification::assertSentToTimes($came, EventRecapInvite::class, 1);
        Notification::assertSentToTimes($event->presenter, PresenterSlidesRequest::class, 1);
        Notification::assertNothingSentTo([$missed, $cancelled]);

        // Checked in late.
        $event->registrations()->whereBelongsTo($missed)->sole()->state->transitionTo(Attended::class);
        $this->artisan('events:invite-recaps');
        Notification::assertSentToTimes($missed, EventRecapInvite::class, 1);
        Notification::assertSentToTimes($came, EventRecapInvite::class, 1);

        // The presenter was corrected afterwards.
        $event->update(['presenter_id' => $missed->id]);
        $this->artisan('events:invite-recaps');
        $this->artisan('events:invite-recaps');
        Notification::assertSentToTimes($missed, PresenterSlidesRequest::class, 1);

        // Switched off before the queue got to it.
        Feature::EventRecaps->switch(false);
        $this->assertFalse((new EventRecapInvite($event))->shouldSend($came, 'mail'));
    }

    public function test_an_event_of_many_days_is_followed_up_when_it_ends(): void
    {
        Notification::fake();
        Feature::EventRecaps->switch(true);
        $this->travelTo('2027-01-04 09:00:00');
        $event = Event::factory()->create(['starts_at' => now(), 'ends_at' => now()->addDays(8)]);
        $member = Registration::factory()->for($event)->create()->user;

        $this->travelTo('2027-01-08 10:00:00');
        $this->artisan('events:invite-recaps');
        Notification::assertNothingSent();

        $this->travelTo('2027-01-13 10:00:00');
        $this->artisan('events:invite-recaps');
        Notification::assertSentToTimes($member, EventRecapInvite::class, 1);
    }

    public function test_the_invitation_opens_the_share_form_with_the_event_picked(): void
    {
        $event = Event::factory()->create(['starts_at' => now()->subDay()]);

        Filament::setCurrentPanel('member');
        Livewire::withQueryParams(['event' => $event->id])
            ->actingAs(User::factory()->create())
            ->test(CreateSharedFile::class)
            ->assertSchemaStateSet(['event_id' => $event->id]);
    }
}
