<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Location;
use App\Models\Membership;
use App\Models\Registration;
use App\Models\User;
use App\Notifications\EventReminder;
use App\Notifications\MovedUpFromWaitlist;
use App\Notifications\RegistrationConfirmed;
use App\States\Registration\Cancelled;
use App\States\Registration\Waitlisted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class EventEmailsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2027-01-11 12:00:00');
    }

    public function test_registering_sends_one_confirmation(): void
    {
        Notification::fake();
        $event = Event::factory()->create(['starts_at' => now()->addWeek()]);
        $user = User::factory()->create();

        $event->register($user);
        $event->register($user);

        Notification::assertSentToTimes($user, RegistrationConfirmed::class, 1);
    }

    public function test_the_waitlist_hears_nothing_until_a_seat_opens(): void
    {
        Notification::fake();
        $event = Event::factory()->withCapacity(1)->create(['starts_at' => now()->addWeek()]);
        $seat = $event->register(User::factory()->create());
        $waiting = User::factory()->create();

        $event->register($waiting);
        Notification::assertNothingSentTo($waiting);

        $seat->cancel();
        Notification::assertSentToTimes($waiting, MovedUpFromWaitlist::class, 1);
        Notification::assertNotSentTo($waiting, RegistrationConfirmed::class);
    }

    public function test_the_reminder_goes_out_once_in_the_day_before_the_event(): void
    {
        Notification::fake();
        $registration = Registration::factory()->for(Event::factory()->state(['starts_at' => now()->addHours(25)]))->create();

        $this->artisan('events:send-reminders')->assertSuccessful();
        Notification::assertNothingSent();

        $this->travel(1)->hours();
        $this->artisan('events:send-reminders')->assertSuccessful();
        $this->artisan('events:send-reminders')->assertSuccessful();

        Notification::assertSentToTimes($registration->user, EventReminder::class, 1);
        $this->assertNotNull($registration->fresh()->reminded_at);
    }

    public function test_only_confirmed_seats_at_published_upcoming_events_are_reminded(): void
    {
        Notification::fake();
        $tomorrow = Event::factory()->create(['starts_at' => now()->addHours(20)]);
        Registration::factory()->for($tomorrow)->create(['state' => Waitlisted::class]);
        Registration::factory()->for($tomorrow)->create(['state' => Cancelled::class]);
        Registration::factory()->for(Event::factory()->draft()->state(['starts_at' => now()->addHours(20)]))->create();
        Registration::factory()->for(Event::factory()->state(['starts_at' => now()->subHour()]))->create();

        $this->artisan('events:send-reminders')->assertSuccessful();

        Notification::assertNothingSent();
    }

    public function test_registering_within_a_day_of_the_start_does_not_also_send_a_reminder(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        Event::factory()->create(['starts_at' => now()->addHours(5)])->register($user);

        $this->artisan('events:send-reminders')->assertSuccessful();

        Notification::assertSentTo($user, RegistrationConfirmed::class);
        Notification::assertNotSentTo($user, EventReminder::class);
    }

    public function test_moving_an_event_reminds_people_again_before_the_new_date(): void
    {
        Notification::fake();
        $event = Event::factory()->create(['starts_at' => now()->addHours(20)]);
        $registration = Registration::factory()->for($event)->create();
        $this->artisan('events:send-reminders');

        $event->update(['starts_at' => now()->addWeek()]);
        $this->artisan('events:send-reminders');
        Notification::assertSentToTimes($registration->user, EventReminder::class, 1);

        $this->travelTo($event->starts_at->subHours(20));
        $this->artisan('events:send-reminders');
        Notification::assertSentToTimes($registration->user, EventReminder::class, 2);
    }

    public function test_a_seat_cancelled_while_the_email_was_queued_sends_nothing(): void
    {
        $registration = Registration::factory()->for(Event::factory()->state(['starts_at' => now()->addHours(20)]))->create();
        $reminder = new EventReminder($registration);
        $this->assertTrue($reminder->shouldSend($registration->user, 'mail'));

        $registration->cancel();

        $this->assertFalse($reminder->shouldSend($registration->user, 'mail'));
    }

    public function test_a_queued_email_is_dropped_when_the_event_is_unpublished(): void
    {
        $registration = Registration::factory()->for(Event::factory()->state(['starts_at' => now()->addHours(20)]))->create();
        $reminder = new EventReminder($registration);

        $registration->event->update(['published_at' => null]);

        $this->assertFalse($reminder->shouldSend($registration->user, 'mail'));
        $this->assertFalse((new RegistrationConfirmed($registration))->shouldSend($registration->user, 'mail'));
    }

    public function test_moving_an_event_drops_the_reminder_already_queued_for_the_old_time(): void
    {
        $registration = Registration::factory()->for(Event::factory()->state(['starts_at' => now()->addHours(20)]))->create();
        $queued = new EventReminder($registration);

        $registration->event->update(['starts_at' => now()->addHours(22)]);

        $this->assertFalse($queued->shouldSend($registration->user, 'mail'));
        $this->assertTrue((new EventReminder($registration))->shouldSend($registration->user, 'mail'));
    }

    public function test_a_reminder_that_could_not_be_queued_is_tried_again(): void
    {
        $registration = Registration::factory()->for(Event::factory()->state(['starts_at' => now()->addHours(20)]))->create();
        config(['queue.default' => 'database']);
        Schema::rename('jobs', 'jobs_offline');

        $this->artisan('events:send-reminders')->assertFailed();
        $this->assertNull($registration->fresh()->reminded_at);

        Schema::rename('jobs_offline', 'jobs');
        $this->artisan('events:send-reminders')->assertSuccessful();
        $this->assertNotNull($registration->fresh()->reminded_at);
    }

    public function test_the_email_has_the_details_and_a_calendar_file(): void
    {
        $event = Event::factory()
            ->for(Location::factory()->state(['name' => "Smith & Sons' Shop", 'address' => '45 Park Rd']))
            ->create(['title' => 'Turning Night', 'starts_at' => now()->addHours(20), 'stream_url' => 'https://example.com/live_now']);
        $registration = Registration::factory()->for($event)->create();

        $mail = (new EventReminder($registration))->toMail($registration->user);

        $this->assertInstanceOf(MailMessage::class, $mail);
        $this->assertSame('Reminder: Turning Night is tomorrow', $mail->subject);
        $this->assertSame($event->slug.'.ics', $mail->rawAttachments[0]['name']);
        $this->assertStringContainsString('LOCATION:Smith & Sons\' Shop\, 45 Park Rd', $mail->rawAttachments[0]['data']);

        $html = (string) $mail->render();
        $this->assertStringContainsString('Tuesday, January 12, 2027, 8:00 AM', $html);
        $this->assertStringContainsString('45 Park Rd', $html);
        $this->assertStringContainsString('href="https://example.com/live_now"', $html);
        $this->assertStringNotContainsString('&amp;amp;', $html);
    }

    public function test_a_real_delivery_carries_the_calendar_file(): void
    {
        $user = User::factory()->create();
        Event::factory()->create(['starts_at' => now()->addWeek()])->register($user);

        $messages = Mail::mailer()->getSymfonyTransport()->messages();

        $this->assertCount(1, $messages);
        $raw = $messages->first()->toString();
        $this->assertStringContainsString('Content-Type: text/calendar', $raw);
        $this->assertStringContainsString($user->email, $raw);
    }

    public function test_the_calendar_file_uses_utc_so_every_calendar_shows_local_time(): void
    {
        config(['app.timezone' => 'America/New_York']);
        date_default_timezone_set('America/New_York');

        try {
            $event = Event::factory()->create(['title' => 'Saws, Planes; and More', 'starts_at' => '2027-01-12 18:30:00', 'ends_at' => '2027-01-12 20:30:00']);

            $this->get(route('events.calendar', $event))
                ->assertOk()
                ->assertHeader('Content-Type', 'text/calendar; charset=utf-8')
                ->assertSee("DTSTART:20270112T233000Z\r\nDTEND:20270113T013000Z\r\n", false)
                ->assertSee('SUMMARY:Saws\, Planes\; and More', false);
        } finally {
            date_default_timezone_set('UTC');
        }
    }

    public function test_long_calendar_lines_are_folded_without_breaking_characters(): void
    {
        $title = str_repeat('Möbel ', 40).'Ende';
        $body = $this->get(route('events.calendar', Event::factory()->create(['title' => $title, 'slug' => 'moebel'])))->getContent();

        foreach (explode("\r\n", $body) as $line) {
            $this->assertLessThanOrEqual(75, strlen($line));
            $this->assertTrue(mb_check_encoding($line, 'UTF-8'));
        }

        $this->assertStringContainsString("SUMMARY:{$title}", str_replace("\r\n ", '', $body));
    }

    public function test_the_calendar_file_hides_the_address_of_members_only_events_from_guests(): void
    {
        $event = Event::factory()->membersOnly()
            ->for(Location::factory()->state(['name' => 'Private Shop', 'address' => '9 Hidden Ln']))
            ->create(['summary' => 'Ring the bell', 'stream_url' => 'https://example.com/secret']);

        $this->get(route('events.calendar', $event))
            ->assertOk()
            ->assertSee($event->title)
            ->assertDontSee('Private Shop')
            ->assertDontSee('9 Hidden Ln')
            ->assertDontSee('Ring the bell')
            ->assertDontSee('secret');

        $member = User::factory()->create();
        Membership::factory()->for($member)->create();
        $this->actingAs($member)->get(route('events.calendar', $event))->assertSee('9 Hidden Ln');
    }

    public function test_draft_events_have_no_calendar_file(): void
    {
        $this->get(route('events.calendar', Event::factory()->draft()->create()))->assertNotFound();
    }

    public function test_the_event_page_offers_the_calendar_file_until_the_event_starts(): void
    {
        $event = Event::factory()->create(['starts_at' => now()->addDay()]);

        $this->get(route('events.show', $event))->assertSee(route('events.calendar', $event));

        $this->travel(2)->days();
        $this->get(route('events.show', $event))->assertDontSee(route('events.calendar', $event));
    }
}
