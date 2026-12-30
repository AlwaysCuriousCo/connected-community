<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Filament\Community\Resources\Events\Pages\EditEvent;
use App\Filament\Community\Resources\Events\Pages\ListEvents;
use App\Models\Event;
use App\Models\Location;
use App\Models\User;
use App\Notifications\EventCancelled;
use App\Notifications\EventChanged;
use App\Notifications\EventReminder;
use App\Notifications\MovedUpFromWaitlist;
use App\Notifications\RegistrationConfirmed;
use App\Notifications\RegistrationNotification;
use App\Notifications\WaitlistJoined;
use App\States\Registration\Confirmed;
use App\States\Registration\Waitlisted;
use DomainException;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Spatie\Permission\Models\Role as RoleModel;
use Tests\TestCase;

class EventChangesTest extends TestCase
{
    use RefreshDatabase;

    public function test_changing_the_time_or_place_tells_everyone_signed_up_once(): void
    {
        config(['queue.default' => 'database']);
        $event = Event::factory()->withCapacity(1)->create(['title' => 'Bench Night', 'starts_at' => now()->addWeek()]);
        $event->register($seated = User::factory()->create());
        $event->register($waiting = User::factory()->create());
        $event->register(User::factory()->create())->cancel();
        $this->work();
        $this->clearMail();

        $event->update(['starts_at' => now()->addWeeks(2)]);
        $event->update(['location_id' => Location::factory()->create(['name' => 'New Hall'])->id]);
        $event->update(['summary' => 'Only the text changed']);
        $this->travel(6)->minutes();
        $this->work();

        $mail = collect(Mail::mailer('array')->getSymfonyTransport()->messages())->map->getOriginalMessage();
        $this->assertEqualsCanonicalizing([$seated->email, $waiting->email], $mail->map(fn ($message) => $message->getTo()[0]->getAddress())->all());
        $this->assertStringContainsString('New Hall', $mail->first()->getHtmlBody());
        $this->assertSame('New time and place: Bench Night', $mail->first()->getSubject());
    }

    public function test_someone_already_told_the_new_details_is_not_told_again(): void
    {
        config(['queue.default' => 'database']);
        $event = Event::factory()->withCapacity(1)->create(['starts_at' => now()->addWeek(), 'price_cents' => 1000]);
        $event->register($seated = User::factory()->create());
        $event->register($promoted = User::factory()->create());
        $this->work();
        $this->clearMail();
        $this->travel(1)->minutes();

        $event->update(['starts_at' => now()->addWeeks(2), 'capacity' => 2]);
        $this->travel(1)->minutes();
        $this->work();
        $this->travel(6)->minutes();
        $this->work();

        $subjects = collect(Mail::mailer('array')->getSymfonyTransport()->messages())->map->getOriginalMessage()
            ->mapToGroups(fn ($message) => [$message->getTo()[0]->getAddress() => $message->getSubject()]);
        $this->assertSame(["You have a seat: {$event->title}"], $subjects[$promoted->email]->all());
        $this->assertSame(["New time: {$event->title}"], $subjects[$seated->email]->all());
    }

    public function test_a_new_place_on_the_day_is_told_even_after_the_reminder(): void
    {
        config(['queue.default' => 'database']);
        $event = Event::factory()->create(['starts_at' => now()->addHours(5), 'ends_at' => now()->addHours(7)]);
        $event->register(User::factory()->create());
        $this->work();
        $this->clearMail();
        $this->travel(1)->minutes();

        $event->update(['location_id' => Location::factory()->create()->id, 'ends_at' => now()->addHours(8)]);
        $this->travel(6)->minutes();
        $this->work();

        $this->assertCount(1, Mail::mailer('array')->getSymfonyTransport()->messages());
    }

    public function test_moving_an_event_to_start_right_away_still_tells_people(): void
    {
        config(['queue.default' => 'database']);
        $event = Event::factory()->create(['starts_at' => now()->addHours(3), 'ends_at' => null]);
        $event->register(User::factory()->create());
        $this->work();
        $this->clearMail();
        $this->travel(1)->minutes();

        $event->update(['starts_at' => now()->addMinutes(2)]);
        $this->travel(3)->minutes();
        $this->work();

        $this->assertCount(1, Mail::mailer('array')->getSymfonyTransport()->messages());
    }

    public function test_only_people_with_a_seat_are_asked_to_pay(): void
    {
        Notification::fake();
        $event = Event::factory()->withCapacity(1)->create(['price_cents' => 1000]);
        $seat = $event->register(User::factory()->create());
        $waiting = $event->register(User::factory()->create());
        $body = fn (RegistrationNotification $email): string => (string) $email->toMail($email->registration->user)->render();

        $this->assertStringContainsString('is due before the event', $body(new RegistrationConfirmed($seat)));
        $this->assertStringNotContainsString('is due before the event', $body(new WaitlistJoined($waiting)));

        $event->cancel();
        $this->assertStringNotContainsString('is due before the event', $body(new EventCancelled($seat->fresh())));
    }

    public function test_unpublishing_does_not_make_an_event_with_registrations_deletable(): void
    {
        Notification::fake();
        RoleModel::findOrCreate(Role::CommunityManager->value);
        $event = Event::factory()->create();
        $event->register(User::factory()->create());
        $event->update(['published_at' => null]);

        Filament::setCurrentPanel('community');
        Livewire::actingAs(User::factory()->create()->assignRole(Role::CommunityManager))
            ->test(EditEvent::class, ['record' => $event->getRouteKey()])
            ->assertActionHidden('delete');

        $empty = Event::factory()->create();
        Livewire::test(ListEvents::class)->selectTableRecords([$event, $empty])->callAction(TestAction::make('delete')->table()->bulk());
        $this->assertModelExists($event);
        $this->assertModelMissing($empty);
    }

    public function test_someone_moved_up_by_an_edit_that_also_changes_the_time_hears_about_the_seat(): void
    {
        config(['queue.default' => 'database']);
        $event = Event::factory()->withCapacity(1)->create(['title' => 'Bench Night', 'starts_at' => now()->addHours(5), 'ends_at' => null]);
        $event->register(User::factory()->create());
        $event->register($waiting = User::factory()->create());
        $this->work();
        $this->clearMail();

        $event->update(['capacity' => 2, 'starts_at' => now()->addMinutes(50)]);
        $this->work();

        $subjects = collect(Mail::mailer('array')->getSymfonyTransport()->messages())->map->getOriginalMessage()
            ->filter(fn ($message): bool => $message->getTo()[0]->getAddress() === $waiting->email)->map->getSubject();
        $this->assertSame(['You have a seat: Bench Night'], $subjects->values()->all());
    }

    public function test_drafts_and_past_events_change_quietly(): void
    {
        Notification::fake();
        $draft = Event::factory()->draft()->create();
        $past = Event::factory()->create(['starts_at' => now()->subDay()]);

        foreach ([$draft, $past] as $event) {
            $event->registrations()->create(['user_id' => User::factory()->create()->id]);
            $event->update(['ends_at' => $event->starts_at->addHours(3)]);
        }

        Notification::assertNothingSent();
    }

    public function test_cancelling_tells_everyone_keeps_the_page_and_stops_everything_else(): void
    {
        Notification::fake();
        RoleModel::findOrCreate(Role::CommunityManager->value);
        $event = Event::factory()->withCapacity(1)->create(['starts_at' => now()->addHours(20)]);
        $registration = $event->register(User::factory()->create());
        $event->register(User::factory()->create());

        Filament::setCurrentPanel('community');
        Livewire::actingAs(User::factory()->create()->assignRole(Role::CommunityManager))
            ->test(EditEvent::class, ['record' => $event->getRouteKey()])
            ->assertActionHidden('delete')
            ->callAction('cancelEvent', ['note' => 'Closed for snow.'])
            ->assertActionVisible('delete');

        Notification::assertSentTimes(EventCancelled::class, 2);
        $html = (string) (new EventCancelled($registration->fresh()))->toMail($registration->user)->render();
        $this->assertStringContainsString('Closed for snow.', $html);

        auth()->logout();
        $this->get(route('events.show', $event))->assertOk()->assertSee(['This event is cancelled', 'Closed for snow.'])->assertDontSee('Sign in to register');

        $registration->fresh()->cancel();
        $this->artisan('events:send-reminders');
        Notification::assertNotSentTo(User::all(), MovedUpFromWaitlist::class);
        Notification::assertNotSentTo(User::all(), EventReminder::class);

        $this->expectException(DomainException::class);
        $event->fresh()->register(User::factory()->create());
    }

    public function test_adding_seats_moves_people_up_from_the_waitlist(): void
    {
        Notification::fake();
        $event = Event::factory()->withCapacity(1)->create();
        $people = User::factory(4)->create()->each(function (User $user) use ($event): void {
            $event->register($user);
            $this->travel(1)->minutes();
        });

        $event->update(['capacity' => 3]);

        $this->assertSame(3, $event->registrations()->whereState('state', Confirmed::class)->count());
        $this->assertTrue($event->registrations()->whereBelongsTo($people->last())->sole()->state->equals(Waitlisted::class));
        Notification::assertSentTimes(MovedUpFromWaitlist::class, 2);
        Notification::assertNotSentTo($people, EventChanged::class);
    }

    private function work(): void
    {
        $this->artisan('queue:work', ['connection' => 'database', '--stop-when-empty' => true, '--memory' => 1024]);
    }

    private function clearMail(): void
    {
        Mail::mailer('array')->getSymfonyTransport()->flush();
    }

    public function test_seats_added_before_a_scheduled_publish_go_to_the_waitlist_first(): void
    {
        Notification::fake();
        $event = Event::factory()->withCapacity(1)->create(['starts_at' => now()->addWeek()]);
        $event->register(User::factory()->create());
        $first = $event->register(User::factory()->create());
        $second = $event->register(User::factory()->create());
        $event->update(['published_at' => now()->addHour(), 'capacity' => 2]);
        $event->register(User::factory()->create());
        $this->assertTrue($first->fresh()->state->equals(Waitlisted::class), 'Too early: the seat email is not sent yet.');
        $this->travel(2)->hours();

        $this->assertTrue($event->register(User::factory()->create())->state->equals(Waitlisted::class));
        $this->assertTrue($first->fresh()->state->equals(Confirmed::class));

        $event->update(['published_at' => now()->addHour(), 'capacity' => 3]);
        $this->travel(2)->hours();
        $this->artisan('events:fill-seats')->assertSuccessful();
        $this->assertTrue($second->fresh()->state->equals(Confirmed::class));
    }

    public function test_a_change_email_neither_hides_a_new_seat_nor_brings_the_reminder_back(): void
    {
        Notification::fake();
        $event = Event::factory()->create(['starts_at' => now()->addHours(10)]);
        $registration = $event->register($user = User::factory()->create());
        $notice = new EventChanged($registration->fresh(), ['starts_at' => now()->addHours(5)->toDateTimeString(), 'ends_at' => null, 'location_id' => null]);

        $this->assertTrue($notice->shouldSend($user, 'mail'));
        $notice->afterSending($user, 'mail', null);
        $notice->failed();

        $this->assertFalse((new EventReminder($registration->fresh()))->shouldSend($user, 'mail'));
        $this->assertTrue((new MovedUpFromWaitlist($registration->fresh()))->shouldSend($user, 'mail'));
    }
}
