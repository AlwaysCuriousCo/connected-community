<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Filament\Community\Pages\ManageTerms;
use App\Filament\Community\Resources\Events\EventResource;
use App\Filament\Community\Resources\Events\Pages\CreateEvent;
use App\Filament\Community\Resources\Events\Pages\EditEvent;
use App\Filament\Community\Resources\Events\Pages\ListEvents;
use App\Filament\Community\Resources\Events\RelationManagers\RegistrationsRelationManager;
use App\Filament\Community\Resources\Locations\LocationResource;
use App\Filament\Community\Resources\Locations\Pages\EditLocation;
use App\Filament\Community\Widgets\CommunityActivity;
use App\Models\Event;
use App\Models\Location;
use App\Models\Page;
use App\Models\Taxonomy;
use App\Models\Term;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class LocationManagerTest extends TestCase
{
    use RefreshDatabase;

    private Location $mine;

    private Location $other;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
        [$this->mine, $this->other] = Location::factory(2)->create()->all();
        $this->manager = User::factory()->create();
        $this->manager->managedLocations()->attach($this->mine);
        Filament::setCurrentPanel('community');
    }

    public function test_they_reach_only_locations_and_events_in_the_community_panel(): void
    {
        $this->actingAs($this->manager)->get('/community')->assertOk()->assertDontSeeLivewire(CommunityActivity::class);
        $this->get('/admin')->assertForbidden();
        $this->get('/finance')->assertForbidden();

        // Anything added to the panel later must be closed too, or listed here on purpose.
        foreach (Filament::getPanel('community')->getResources() as $resource) {
            $allowed = in_array($resource, [EventResource::class, LocationResource::class], true);

            $this->get($resource::getUrl('index', panel: 'community'))->assertStatus($allowed ? 200 : 403);
        }

        $this->get(ManageTerms::getUrl(['taxonomy' => Taxonomy::first()], panel: 'community'))->assertForbidden();
        $this->get(route('pages.show', Page::factory()->create(['status' => 'draft'])))->assertNotFound();
    }

    public function test_they_manage_their_own_location_and_events_but_no_others(): void
    {
        $event = Event::factory()->for($this->mine)->create();
        $foreign = Event::factory()->for($this->other)->create();
        $unplaced = Event::factory()->create(['location_id' => null]);
        $this->actingAs($this->manager);

        Livewire::test(ListEvents::class)->assertCanSeeTableRecords([$event])->assertCanNotSeeTableRecords([$foreign, $unplaced]);

        $this->get(EventResource::getUrl('edit', ['record' => $event]))->assertOk()->assertDontSee('View records');
        $this->get(EventResource::getUrl('edit', ['record' => $foreign]))->assertNotFound();
        $this->get(EventResource::getUrl('edit', ['record' => $unplaced]))->assertNotFound();
        $this->get(LocationResource::getUrl('edit', ['record' => $this->mine]))->assertOk();
        $this->get(LocationResource::getUrl('edit', ['record' => $this->other]))->assertNotFound();
        $this->get(LocationResource::getUrl('create'))->assertForbidden();
        $this->assertFalse($this->manager->can('delete', $this->mine));
        Livewire::test(RegistrationsRelationManager::class, ['ownerRecord' => $foreign, 'pageClass' => EditEvent::class])->assertForbidden();
    }

    public function test_they_can_only_put_events_at_their_own_locations(): void
    {
        $this->actingAs($this->manager);
        $data = ['title' => 'Bowl Turning', 'starts_at' => now()->addWeek(), 'taxonomy_category' => Term::where('slug', 'class')->value('id')];

        foreach ([$this->other->id, null] as $locationId) {
            Livewire::test(CreateEvent::class)
                ->fillForm([...$data, 'location_id' => $locationId])
                ->call('create')
                ->assertHasFormErrors(['location_id']);
        }

        // Sent directly, as if the hidden "+" button had been clicked.
        Livewire::test(CreateEvent::class)
            ->call('mountAction', 'createOption', [], ['schemaComponent' => 'form.location_id'])
            ->assertSet('mountedActions', []);

        Livewire::test(CreateEvent::class)
            ->fillForm([...$data, 'location_id' => $this->mine->id])
            ->call('create')
            ->assertHasNoFormErrors();

        $event = Event::sole();
        $this->assertTrue($event->location->is($this->mine));

        Livewire::test(EditEvent::class, ['record' => $event->getRouteKey()])
            ->fillForm(['location_id' => $this->other->id])
            ->call('save')
            ->assertHasFormErrors(['location_id']);
    }

    public function test_only_community_managers_choose_managers(): void
    {
        $colleague = User::factory()->create();

        Livewire::actingAs($this->manager)
            ->test(EditLocation::class, ['record' => $this->mine->getRouteKey()])
            ->assertFormFieldDoesNotExist('managers')
            ->set('data.managers', [$colleague->id])
            ->fillForm(['description' => 'Bench room', 'links' => [['type' => 'website', 'url' => 'https://example.com']]])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('Bench room', $this->mine->refresh()->description);
        $this->assertSame([$this->manager->id], $this->mine->managers()->pluck('users.id')->all());

        Livewire::actingAs(User::factory()->create()->assignRole(Role::CommunityManager))
            ->test(EditLocation::class, ['record' => $this->mine->getRouteKey()])
            ->fillForm(['managers' => [$this->manager->id, $colleague->id]])
            ->call('save')
            ->assertHasNoFormErrors();

        // The control for the refusal above: the same call opens the form for staff.
        Livewire::test(CreateEvent::class)
            ->call('mountAction', 'createOption', [], ['schemaComponent' => 'form.location_id'])
            ->assertCount('mountedActions', 1)
            ->set('mountedActions.0.data.name', 'Pop-up Shop')
            ->call('callMountedAction');
        $this->assertDatabaseHas('locations', ['name' => 'Pop-up Shop', 'is_public' => false]);

        $this->assertTrue($colleague->fresh()->managesLocation($this->mine->id));
    }

    public function test_access_ends_with_the_assignment_even_on_a_page_already_open(): void
    {
        $event = Event::factory()->for($this->mine)->create();
        $registration = $event->register(User::factory()->create());
        $this->manager->managedLocations()->attach($this->other);

        $page = Livewire::actingAs($this->manager)
            ->test(RegistrationsRelationManager::class, ['ownerRecord' => $event, 'pageClass' => EditEvent::class])
            ->assertCanSeeTableRecords([$registration]);

        $this->manager->managedLocations()->detach($this->mine);
        $this->actingAs($this->manager->fresh());

        $page->call('$refresh')->assertForbidden();
        $this->get(EventResource::getUrl('edit', ['record' => $event]))->assertNotFound();

        $this->manager->managedLocations()->detach();
        $this->actingAs($this->manager->fresh())->get('/community')->assertForbidden();
    }

    public function test_they_register_only_people_who_chose_to_be_listed(): void
    {
        $event = Event::factory()->for($this->mine)->create();
        $listed = User::factory()->create(['directory_visible' => true]);
        $unlisted = User::factory()->create();
        $this->actingAs($this->manager);
        $page = fn () => Livewire::test(RegistrationsRelationManager::class, ['ownerRecord' => $event, 'pageClass' => EditEvent::class]);

        $page()->callTableAction('register', data: ['user_id' => $unlisted->id])->assertHasTableActionErrors(['user_id']);
        $page()->callTableAction('register', data: ['user_id' => $listed->id])->assertHasNoTableActionErrors();

        $this->assertSame([$listed->id], $event->registrations()->pluck('user_id')->all());

        $form = Livewire::test(EditEvent::class, ['record' => $event->getRouteKey()]);
        $form->fillForm(['presenter_id' => $unlisted->id])->call('save')->assertHasFormErrors(['presenter_id']);
        $form->fillForm(['presenter_id' => $listed->id])->call('save')->assertHasNoFormErrors(['presenter_id']);
    }
}
