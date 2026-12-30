<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Filament\Community\Resources\Members\MemberResource;
use App\Filament\Community\Resources\Members\Pages\ListMembers;
use App\Models\Location;
use App\Models\Membership;
use App\Models\MembershipPlan;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class CommunityMembersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
        Filament::setCurrentPanel('community');
        $this->actingAs(User::factory()->create()->assignRole(Role::CommunityManager));
    }

    #[TestWith(['account'])]
    #[TestWith(['paid'])]
    public function test_the_list_agrees_with_who_counts_as_a_member(string $mode): void
    {
        config(['community.membership' => $mode]);

        $membership = Membership::factory()->for(MembershipPlan::factory()->create(['slug' => 'test-plan']), 'plan');

        $users = collect([
            User::factory()->has($membership)->create(['directory_visible' => false]),
            User::factory()->has($membership)->suspended()->create(),
            User::factory()->has($membership->expired())->create(),
            User::factory()->has($membership->state(['cancelled_at' => now()]))->create(),
            User::factory()->has($membership)->has($membership->state(['starts_at' => today()->addYear(), 'expires_at' => today()->addYears(2)]))->create(),
            User::factory()->unverified()->create(),
            User::factory()->create(),
        ]);
        [$members, $others] = $users->partition(fn (User $user): bool => $user->isMember());

        Livewire::test(ListMembers::class)
            ->assertCanSeeTableRecords($members)
            ->assertCanNotSeeTableRecords($others);
    }

    public function test_opted_in_members_with_an_unverified_email_are_marked_as_not_in_the_directory(): void
    {
        $membership = Membership::factory()->for(MembershipPlan::factory()->create(['slug' => 'test-plan']), 'plan');
        $listed = User::factory()->has($membership)->create(['directory_visible' => true]);
        $unverified = User::factory()->unverified()->has($membership)->create(['directory_visible' => true]);
        config(['community.membership' => 'paid']);

        Livewire::test(ListMembers::class)
            ->assertTableColumnStateSet('directory_status', null, $listed)
            ->assertTableColumnStateSet('directory_status', 'Not in directory', $unverified);
    }

    public function test_switching_view_keeps_the_search(): void
    {
        config(['community.membership' => 'account']);
        $found = User::factory()->create(['name' => 'Robin Turner']);
        $other = User::factory()->create(['name' => 'Sam Carver']);

        Livewire::test(ListMembers::class)
            ->searchTable('Robin')
            ->assertCanSeeTableRecords([$found])
            ->assertSee($found->email)
            ->callAction('switchView')
            ->assertSet('showsCards', false)
            ->assertSee('Email address')
            ->assertCanSeeTableRecords([$found])
            ->assertCanNotSeeTableRecords([$other])
            ->callAction('switchView')
            ->assertSet('showsCards', true)
            ->assertCanSeeTableRecords([$found]);
    }

    public function test_members_sit_below_the_dashboard_and_credentials_are_off_the_menu(): void
    {
        $this->get('/community')->assertOk();

        $labels = collect(Filament::getNavigation())
            ->flatMap(fn ($group) => $group->getItems())
            ->map(fn ($item): string => $item->getLabel())
            ->values();

        $this->assertSame(['Dashboard', 'Members'], $labels->take(2)->all());
        $this->assertNotContains('Credentials', $labels);
        $this->get('/community/credentials')->assertOk();
    }

    public function test_every_person_has_a_page_that_only_staff_can_open(): void
    {
        config(['community.membership' => 'account']);
        $member = User::factory()->create(['name' => 'Robin Turner', 'bio' => 'Bowls and spoons', 'directory_visible' => true]);
        $suspended = User::factory()->suspended()->create();

        $this->get(MemberResource::getUrl('view', ['record' => $member]))
            ->assertOk()
            ->assertSee(['Robin Turner', $member->email, 'Bowls and spoons'])
            ->assertDontSee('Not in directory');
        $this->get(MemberResource::getUrl('view', ['record' => $suspended]))->assertOk()->assertSee('Suspended');

        $locationManager = User::factory()->create();
        $locationManager->managedLocations()->attach(Location::factory()->create());
        $this->actingAs($locationManager)->get(MemberResource::getUrl('view', ['record' => $member]))->assertForbidden();
    }
}
