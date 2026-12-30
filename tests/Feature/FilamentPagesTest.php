<?php

namespace Tests\Feature;

use App\Enums\Feature;
use App\Enums\Role;
use App\Enums\TaxonomySubject;
use App\Filament\Admin\Resources\Users\Pages\ListUsers;
use App\Filament\Admin\Resources\Users\UserResource;
use App\Models\Event;
use App\Models\Taxonomy;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Renders every resource page in every panel so a broken form or table
 * schema fails here rather than in front of the board.
 */
class FilamentPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_resource_list_create_view_and_edit_page_renders_for_an_admin(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = User::factory()->create()->assignRole(Role::Admin);
        $event = Event::factory()->withCapacity(5)->create();
        $event->register(User::factory()->create());

        foreach (Filament::getPanels() as $panel) {
            Filament::setCurrentPanel($panel);
            Feature::FinancePanel->switch($panel->getId() === 'finance');
            Feature::Conversations->switch(true);
            Feature::Posts->switch(true);
            Feature::Groups->switch(true);

            foreach ($panel->getResources() as $resource) {
                $this->actingAs($admin)->get($resource::getUrl('index', panel: $panel->getId()))->assertOk();

                if ($resource::hasPage('create')) {
                    $this->actingAs($admin)->get($resource::getUrl('create', panel: $panel->getId()))->assertOk();
                }

                foreach (['view', 'edit'] as $page) {
                    if ($resource::hasPage($page) && $record = $resource::getModel()::query()->first()) {
                        $this->actingAs($admin)->get($resource::getUrl($page, ['record' => $record], panel: $panel->getId()))->assertOk();
                    }
                }
            }
        }
    }

    public function test_clicking_a_row_in_the_user_list_opens_a_view_page_with_their_terms(): void
    {
        $this->seed(DatabaseSeeder::class);
        Filament::setCurrentPanel('admin');
        $this->actingAs(User::factory()->create()->assignRole(Role::Admin));
        $user = User::factory()->create();

        $table = Livewire::test(ListUsers::class)->instance()->getTable();

        $this->assertSame(UserResource::getUrl('view', ['record' => $user]), $table->getRecordUrl($user));

        $skills = Taxonomy::for(TaxonomySubject::Members)->first();
        $user->syncTerms($skills, [$skills->termNamed('Marquetry')->getKey()]);
        $this->get(UserResource::getUrl('view', ['record' => $user]))->assertOk()->assertSee('Marquetry');
    }

    public function test_the_member_profile_page_renders(): void
    {
        $this->actingAs(User::factory()->create())->get('/member/profile')->assertOk()->assertSee('Show me in the member directory');
    }

    public function test_members_only_see_their_own_registrations(): void
    {
        $event = Event::factory()->create(['title' => 'Mine']);
        $other = Event::factory()->create(['title' => 'Theirs']);
        $me = User::factory()->create();
        $event->register($me);
        $other->register(User::factory()->create());

        $this->actingAs($me)->get('/member/registrations')
            ->assertOk()
            ->assertSee('Mine')
            ->assertDontSee('Theirs');
    }
}
