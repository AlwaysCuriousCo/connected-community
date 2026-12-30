<?php

namespace Tests\Feature;

use App\Enums\Feature;
use App\Enums\Role;
use App\Filament\Admin\Pages\ManageFeatures;
use App\Filament\Finance\Resources\MembershipPlans\MembershipPlanResource;
use App\Filament\Finance\Resources\MembershipPlans\Pages\CreateMembershipPlan;
use App\Filament\Finance\Resources\Memberships\MembershipResource;
use App\Filament\Pages\Dashboard;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class FinancePanelTest extends TestCase
{
    use RefreshDatabase;

    private const FINANCE = [MembershipPlanResource::class, MembershipResource::class];

    private User $admin;

    private User $treasurer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
        $this->admin = User::factory()->create()->assignRole(Role::Admin);
        $this->treasurer = User::factory()->create()->assignRole(Role::Treasurer);
    }

    public function test_treasurers_reach_only_finance_in_the_admin_panel(): void
    {
        $this->actingAs($this->treasurer);
        $panel = Filament::getPanel('admin');

        // Anything added to the panel later must use ForAdmins, or be listed here on purpose.
        foreach ($panel->getResources() as $resource) {
            $this->get($resource::getUrl('index', panel: 'admin'))
                ->assertStatus(in_array($resource, self::FINANCE, true) ? 200 : 403);
        }

        foreach ($panel->getPages() as $page) {
            $this->get($page::getUrl(panel: 'admin'))
                ->assertStatus($page === Dashboard::class ? 200 : 403);
        }
    }

    public function test_finance_is_managed_in_the_admin_panel_by_default(): void
    {
        foreach (self::FINANCE as $resource) {
            $this->actingAs($this->admin)->get($resource::getUrl('index', panel: 'admin'))->assertOk();
        }

        Filament::setCurrentPanel('admin');
        Livewire::actingAs($this->treasurer)
            ->test(CreateMembershipPlan::class)
            ->fillForm(['name' => 'Student', 'slug' => 'student', 'price_cents' => '20.00'])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('membership_plans', ['slug' => 'student', 'price_cents' => 2000]);
    }

    public function test_finance_links_lead_to_the_admin_panel_while_it_is_off(): void
    {
        $this->get('/finance/login')->assertRedirect('/admin/login');

        $this->actingAs($this->treasurer)->get('/finance')->assertRedirect('/admin');
        $this->get('/finance/membership-plans?search=a')->assertRedirect('/admin/membership-plans?search=a');

        $this->actingAs(User::factory()->create())->get('/finance')->assertForbidden();
    }

    public function test_switching_it_on_moves_finance_to_its_own_panel(): void
    {
        Filament::setCurrentPanel('admin');
        Livewire::actingAs($this->admin)
            ->test(ManageFeatures::class)
            ->set('data.'.Feature::FinancePanel->value, true)
            ->call('save');

        foreach (self::FINANCE as $resource) {
            $this->actingAs($this->admin)->get($resource::getUrl('index', panel: 'admin'))->assertForbidden();
            $this->get($resource::getUrl('index', panel: 'finance'))->assertOk();
            $this->actingAs($this->treasurer)->get($resource::getUrl('index', panel: 'finance'))->assertOk();
        }

        $this->get('/admin')->assertForbidden();
        $this->actingAs(User::factory()->create())->get('/finance')->assertForbidden();
    }
}
