<?php

namespace Tests\Feature;

use App\Filament\Member\Resources\Events\Pages\ListEvents;
use App\Models\Event;
use App\Models\Location;
use App\Models\Membership;
use App\Models\Taxonomy;
use App\Models\User;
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

    public function test_only_your_own_registration_is_shown(): void
    {
        $event = Event::factory()->create();
        $event->register($registered = User::factory()->create());

        $this->actingAs($registered)->get('/member/events')->assertSee('Confirmed');
        $this->actingAs(User::factory()->create())->get('/member/events')->assertDontSee('Confirmed');
    }
}
