<?php

namespace Tests\Feature;

use App\Enums\Feature;
use App\Filament\Member\Resources\Events\Actions\ViewEventAction;
use App\Filament\Member\Resources\Events\Pages\ListEvents;
use App\Models\Event;
use App\Models\Location;
use App\Models\Membership;
use App\Models\Taxonomy;
use App\Models\User;
use App\States\Registration\Cancelled;
use App\States\Registration\Confirmed;
use App\States\Registration\Maybe;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MemberEventsTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{string}>
     */
    public static function views(): array
    {
        return ['list' => ['list'], 'cards' => ['cards'], 'calendar' => ['calendar']];
    }

    #[DataProvider('views')]
    public function test_every_view_shows_published_events_and_keeps_members_only_details_private(string $view): void
    {
        $this->travelTo('2027-01-05 12:00');
        Event::factory()->membersOnly()->create([
            'title' => 'Shop Night',
            'summary' => 'Bring your chisels',
            'starts_at' => '2027-01-14 18:30',
            'location_id' => Location::factory()->create(['name' => 'Hidden Barn'])->id,
        ]);
        Event::factory()->draft()->create(['title' => 'Unannounced', 'starts_at' => '2027-01-15 18:30']);

        $this->actingAs(User::factory()->create())
            ->get("/member/events?tab={$view}")
            ->assertOk()
            ->assertSee('Shop Night')
            ->assertDontSee('Unannounced')
            ->assertDontSee('Hidden Barn')
            ->assertDontSee('Bring your chisels');

        if ($view !== 'calendar') {
            $this->actingAs(Membership::factory()->create()->user)
                ->get("/member/events?tab={$view}")
                ->assertSee('Hidden Barn');
        }
    }

    public function test_switching_views_keeps_the_filter_and_is_remembered(): void
    {
        $this->travelTo('2027-01-05 12:00');
        $class = Event::factory()->inCategory('class')->create(['starts_at' => '2027-01-14 18:30']);
        $meeting = Event::factory()->inCategory('meeting')->create(['starts_at' => '2027-01-14 18:30']);
        $category = Taxonomy::where('slug', 'category')->sole();

        $this->actingAs(User::factory()->create());

        $page = Livewire::test(ListEvents::class)
            ->filterTable('taxonomy_category', [$category->terms()->where('slug', 'class')->sole()->id]);

        foreach (['cards', 'calendar', 'list', 'calendar'] as $view) {
            $page->set('activeTab', $view)
                ->assertSee($class->title)
                ->assertDontSee($meeting->title);
        }

        Livewire::test(ListEvents::class)->assertSet('activeTab', 'calendar');
    }

    public function test_the_calendar_pages_by_month_and_includes_past_events(): void
    {
        $this->travelTo('2027-02-10 12:00');
        Event::factory()->create(['title' => 'January Meeting', 'starts_at' => '2027-01-12 18:30']);
        Event::factory()->create(['title' => 'February Meeting', 'starts_at' => '2027-02-09 18:30']);

        $this->actingAs(User::factory()->create());

        Livewire::test(ListEvents::class, ['activeTab' => 'calendar'])
            ->assertSee('February Meeting')
            ->assertDontSee('January Meeting')
            ->set('month', '2027-01')
            ->assertSee('January Meeting')
            ->assertDontSee('February Meeting')
            ->set('month', 'nonsense')
            ->assertSee('February Meeting');
    }

    public function test_one_click_registers_and_only_you_see_it(): void
    {
        $event = Event::factory()->create();
        $this->actingAs($member = User::factory()->create());

        Livewire::test(ListEvents::class)
            ->assertDontSee("You're registered")
            ->callTableAction('register', $event)
            ->assertSee("You're registered")
            ->assertTableActionHidden('register', $event);

        $this->assertTrue($event->registrations()->whereBelongsTo($member)->sole()->state->holdsSeat());

        $this->actingAs(User::factory()->create())->get('/member/events')->assertDontSee("You're registered");
    }

    public function test_a_full_event_offers_the_waitlist(): void
    {
        $event = Event::factory()->withCapacity(1)->create();
        $event->register(User::factory()->create());

        $this->actingAs(User::factory()->create());

        Livewire::test(ListEvents::class)
            ->assertSee('Join the waitlist')
            ->callTableAction('register', $event)
            ->assertSee("You're on the waitlist");
    }

    public function test_nobody_registers_from_the_list_when_the_event_page_would_refuse(): void
    {
        $event = Event::factory()->membersOnly()->create();

        $this->actingAs(User::factory()->create());

        Livewire::test(ListEvents::class)
            ->assertTableActionHidden('register', $event)
            ->assertTableActionVisible('status', $event);
    }

    #[DataProvider('views')]
    public function test_the_popup_shows_details_and_cancels(string $view): void
    {
        $event = Event::factory()->create(['body' => '<p>Bring a sharp plane.</p>']);
        $event->register($member = User::factory()->create());

        $this->actingAs($member);

        Livewire::test(ListEvents::class, ['activeTab' => $view])
            ->set('month', $event->starts_at->format('Y-m'))
            ->mountTableAction(ViewEventAction::NAME, $event)
            ->assertMountedActionModalSee('Bring a sharp plane.')
            ->assertMountedActionModalSee("You're registered.")
            ->callAction('cancel')
            ->assertActionNotMounted()
            ->assertDontSee(["You're registered", 'Confirmed']);

        $this->assertFalse($event->registrations()->sole()->state->holdsSeat());
    }

    public function test_a_drop_in_event_asks_who_is_coming(): void
    {
        Feature::Attendees->switch(true);
        $event = Event::factory()->create(['registration_open' => false]);

        $this->actingAs(User::factory()->create());

        $page = Livewire::test(ListEvents::class)->assertSee("I'm going");

        foreach (['maybe' => Maybe::class, 'confirm' => Confirmed::class, 'cancel' => Cancelled::class] as $answer => $state) {
            $page->mountTableAction(ViewEventAction::NAME, $event)->callAction($answer);

            $this->assertTrue($event->registrations()->sole()->state->equals($state));
        }
    }

    public function test_the_popup_keeps_members_only_details_private(): void
    {
        $event = Event::factory()->membersOnly()->create([
            'body' => '<p>Bring a sharp plane.</p>',
            'stream_url' => 'https://example.com/secret-stream',
            'location_id' => Location::factory()->create(['name' => 'Hidden Barn'])->id,
        ]);

        $this->actingAs(User::factory()->create());

        Livewire::test(ListEvents::class)
            ->mountTableAction(ViewEventAction::NAME, $event)
            ->assertMountedActionModalSee('Shown to members')
            ->assertMountedActionModalDontSee(['Bring a sharp plane.', 'secret-stream', 'Hidden Barn']);
    }
}
