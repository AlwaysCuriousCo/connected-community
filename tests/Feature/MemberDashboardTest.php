<?php

namespace Tests\Feature;

use App\Filament\Member\Widgets\EventReservations;
use App\Models\Announcement;
use App\Models\Event;
use App\Models\Registration;
use App\Models\User;
use App\States\Registration\Cancelled;
use App\States\Registration\Confirmed;
use App\States\Registration\Waitlisted;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class MemberDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_shows_the_members_active_upcoming_reservations_only(): void
    {
        $me = User::factory()->create();
        $reserve = fn (string $title, string $state = Confirmed::class, array $event = [], ?User $user = null) => Registration::factory()
            ->for(Event::factory()->create(['title' => $title, ...$event]))
            ->for($user ?? $me)
            ->create(['state' => $state]);

        $reserve('Turning Class');
        $reserve('Full Class', Waitlisted::class);
        $reserve('Dropped Class', Cancelled::class);
        $reserve('Past Class', event: ['starts_at' => now()->subDay()]);
        $reserve('Neighbour Class', user: User::factory()->create());

        $this->actingAs($me)->get('/member')
            ->assertOk()
            ->assertSeeInOrder(['My event reservations', 'Announcements'])
            ->assertSee(['Turning Class', 'Full Class', 'Waitlisted'])
            ->assertDontSee(['Dropped Class', 'Past Class', 'Neighbour Class']);
    }

    public function test_it_shows_the_five_soonest_reservations(): void
    {
        $me = User::factory()->create();

        foreach ([6, 2, 4, 1, 5, 3] as $days) {
            Event::factory()->create(['title' => "Day {$days} Class", 'starts_at' => now()->addDays($days)])->register($me);
        }

        $this->actingAs($me)->get('/member')
            ->assertSeeInOrder(['Day 1 Class', 'Day 2 Class', 'Day 3 Class', 'Day 4 Class', 'Day 5 Class'])
            ->assertDontSee('Day 6 Class');
    }

    public function test_members_can_cancel_a_reservation_from_the_dashboard(): void
    {
        $me = User::factory()->create();
        $registration = Event::factory()->create()->register($me);

        Livewire::actingAs($me)
            ->test(EventReservations::class)
            ->callAction(TestAction::make('cancel')->table($registration));

        $this->assertTrue($registration->fresh()->state->equals(Cancelled::class));
    }

    public function test_a_new_member_gets_a_profile_button_and_a_way_to_find_events(): void
    {
        $this->actingAs(User::factory()->create(['name' => 'Morgan']))->get('/member')
            ->assertOk()
            ->assertSee(['Welcome, Morgan', 'Edit my profile', 'No upcoming reservations', 'Browse events', 'No announcements yet.'])
            ->assertSee(route('filament.member.auth.profile'));
    }

    public function test_announcements_include_members_only_news_but_not_drafts(): void
    {
        Announcement::factory()->create(['title' => 'Open House']);
        Announcement::factory()->create(['title' => 'Shop Door Code', 'is_public' => false]);
        Announcement::factory()->create(['title' => 'Unfinished', 'published_at' => null]);
        Announcement::factory()->create(['title' => 'Scheduled', 'published_at' => now()->addDay()]);

        $this->actingAs(User::factory()->create())->get('/member')
            ->assertSee(['Open House', 'Shop Door Code', 'Members only'])
            ->assertDontSee(['Unfinished', 'Scheduled']);
    }

    public function test_members_only_news_opens_for_verified_accounts_only(): void
    {
        $private = Announcement::factory()->create(['title' => 'Shop Door Code', 'is_public' => false]);
        $draft = Announcement::factory()->create(['is_public' => false, 'published_at' => null]);

        $this->get(route('news.show', $private))->assertNotFound();
        $this->get(route('news.index'))->assertDontSee('Shop Door Code');

        $this->actingAs(User::factory()->unverified()->create())->get(route('news.show', $private))->assertNotFound();

        $this->actingAs(User::factory()->create());
        $this->get(route('news.show', $private))->assertOk()->assertSee('Shop Door Code');
        $this->get(route('news.index'))->assertSee('Shop Door Code');
        $this->get(route('news.show', $draft))->assertNotFound();
    }
}
