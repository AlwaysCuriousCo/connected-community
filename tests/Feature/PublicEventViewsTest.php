<?php

namespace Tests\Feature;

use App\Enums\EventView;
use App\Enums\Role;
use App\Filament\Admin\Pages\ManageSettings;
use App\Models\Event;
use App\Models\Location;
use App\Models\Taxonomy;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role as RoleModel;
use Tests\TestCase;

class PublicEventViewsTest extends TestCase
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
    public function test_every_view_keeps_drafts_and_members_only_details_from_guests(string $view): void
    {
        $this->travelTo('2027-01-05 12:00');
        Event::factory()->membersOnly()->create([
            'title' => 'Shop Night',
            'summary' => 'Bring your chisels',
            'starts_at' => '2027-01-14 18:30',
            'location_id' => Location::factory()->create(['name' => 'Hidden Barn'])->id,
        ]);
        Event::factory()->draft()->create(['title' => 'Unannounced', 'starts_at' => '2027-01-15 18:30']);

        $this->get("/events?view={$view}")
            ->assertOk()
            ->assertViewHas('view', EventView::from($view))
            ->assertSee('Shop Night')
            ->assertDontSee('Unannounced')
            ->assertDontSee('Hidden Barn')
            ->assertDontSee('Bring your chisels');
    }

    public function test_the_calendar_pages_by_month_and_keeps_the_filter(): void
    {
        $this->travelTo('2027-02-10 12:00');
        Event::factory()->inCategory('class')->create(['title' => 'January Class', 'starts_at' => '2027-01-12 18:30']);
        Event::factory()->inCategory('meeting')->create(['title' => 'January Meeting', 'starts_at' => '2027-01-13 18:30']);
        Event::factory()->inCategory('class')->create(['title' => 'February Class', 'starts_at' => '2027-02-09 18:30']);

        $this->get('/events?view=calendar&category=class')
            ->assertSee('February Class')
            ->assertDontSee('January Class')
            ->assertSee(route('events.index', ['category' => 'class', 'view' => 'calendar', 'month' => '2027-01']));

        $this->get('/events?view=calendar&category=class&month=2027-01')
            ->assertSee('January Class')
            ->assertDontSee('January Meeting')
            ->assertDontSee('February Class');
    }

    public function test_hiding_empty_filters_follows_the_month_shown(): void
    {
        $this->travelTo('2027-02-10 12:00');
        Taxonomy::where('slug', 'category')->sole()->update(['hide_empty' => true]);
        Event::factory()->inCategory('class')->create(['starts_at' => '2027-02-09 18:30']);
        Event::factory()->inCategory('meeting')->create(['starts_at' => '2027-04-13 18:30']);

        $offered = fn (string $url): array => $this->get($url)->viewData('taxonomies')->sole()->terms->pluck('slug')->all();

        $this->assertSame(['class'], $offered('/events?view=calendar'));
        $this->assertSame(['meeting'], $offered('/events?view=calendar&month=2027-04'));
        $this->assertSame(['meeting'], $offered('/events?view=list'));
    }

    public function test_malformed_addresses_fall_back_to_the_defaults(): void
    {
        $this->get('/events?view=nonsense')->assertOk()->assertViewHas('view', EventView::Cards);
        $this->get('/events?view[]=list')->assertOk()->assertViewHas('view', EventView::Cards);
        $this->get('/events?view=calendar&month[]=2027-01')->assertOk()->assertSee(now()->format('F Y'));
    }

    public function test_an_admin_picks_the_view_that_opens_first(): void
    {
        RoleModel::findOrCreate(Role::Admin->value);
        Filament::setCurrentPanel('admin');

        Livewire::actingAs(User::factory()->create()->assignRole(Role::Admin))
            ->test(ManageSettings::class)
            ->assertSet('data.default_event_view', 'cards')
            ->set('data.default_event_view', 'calendar')
            ->call('save')
            ->assertHasNoErrors();

        $this->get('/events')->assertViewHas('view', EventView::Calendar);
        $this->get('/events?view=list')->assertViewHas('view', EventView::List);
    }

    public function test_only_admins_reach_the_settings(): void
    {
        RoleModel::findOrCreate(Role::CommunityManager->value);

        $this->actingAs(User::factory()->create()->assignRole(Role::CommunityManager))
            ->get('/admin/settings')
            ->assertForbidden();
    }
}
