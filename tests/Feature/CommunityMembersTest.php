<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Enums\Role;
use App\Filament\Admin\Resources\Users\Pages\EditUser;
use App\Filament\Community\Resources\Members\MemberResource;
use App\Filament\Community\Resources\Members\Pages\ListMembers;
use App\Filament\Community\Resources\Members\Pages\ViewMember;
use App\Models\Location;
use App\Models\Membership;
use App\Models\MembershipPlan;
use App\Models\User;
use App\Notifications\UserInvitation;
use Database\Seeders\DatabaseSeeder;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\TestWith;
use Spatie\Permission\Models\Permission as PermissionModel;
use Spatie\Permission\Models\Role as RoleModel;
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

    private function actAsMemberManager(): User
    {
        $manager = User::factory()->create()->assignRole(Role::CommunityManager)->givePermissionTo(Permission::ManageMembers);
        $this->actingAs($manager);

        return $manager;
    }

    public function test_a_manager_without_the_permission_cannot_add_or_suspend_anyone(): void
    {
        config(['community.membership' => 'account']);
        $member = User::factory()->create();
        $invited = User::factory()->unverified()->create();
        $suspended = User::factory()->suspended()->create();

        Livewire::withQueryParams(['tab' => 'suspended'])->test(ListMembers::class)
            ->assertActionHidden('addMember')
            ->assertActionHidden(TestAction::make('suspend')->table($member))
            ->assertCanSeeTableRecords([$member])
            ->assertCanNotSeeTableRecords([$invited, $suspended]);

        Livewire::test(ViewMember::class, ['record' => $suspended->getKey()])->assertActionHidden('restore');
    }

    public function test_the_permission_counts_only_for_community_managers(): void
    {
        $member = User::factory()->create()->givePermissionTo(Permission::ManageMembers);
        $manager = $this->actAsMemberManager();

        $this->assertFalse($member->managesMembers());
        $this->assertTrue($manager->managesMembers());

        $manager->suspend();
        $this->assertFalse($manager->managesMembers());
    }

    public function test_an_entitled_manager_adds_a_member_who_gets_an_invitation(): void
    {
        config(['community.membership' => 'account']);
        $this->actAsMemberManager();
        Notification::fake();

        Livewire::test(ListMembers::class)
            ->callAction('addMember', ['name' => 'Nick', 'email' => 'nick@example.com'])
            ->assertHasNoActionErrors()
            ->assertNotified('Invitation sent to nick@example.com')
            ->set('activeTab', 'others')
            ->assertCanSeeTableRecords($added = User::where('email', 'nick@example.com')->get())
            ->callAction('addMember', ['name' => 'Nick again', 'email' => 'nick@example.com'])
            ->assertHasActionErrors(['email']);

        Notification::assertSentTo($added->sole(), UserInvitation::class);
        $this->assertFalse($added->sole()->hasVerifiedEmail());
        $this->assertTrue($added->sole()->roles->isEmpty());
    }

    public function test_an_entitled_manager_suspends_and_restores_a_member(): void
    {
        config(['community.membership' => 'account']);
        $this->actAsMemberManager();
        $member = User::factory()->create();

        $page = Livewire::test(ListMembers::class)
            ->callAction(TestAction::make('suspend')->table($member))
            ->assertNotified('Member suspended')
            ->assertCanNotSeeTableRecords([$member]);
        $this->assertTrue($member->fresh()->isSuspended());

        $page->set('activeTab', 'suspended')
            ->assertCanSeeTableRecords([$member])
            ->callAction(TestAction::make('restore')->table($member))
            ->assertNotified('Member restored');
        $this->assertFalse($member->fresh()->isSuspended());

        Livewire::test(ViewMember::class, ['record' => $member->getKey()])
            ->callAction('suspend')
            ->assertActionVisible('restore');
        $this->assertTrue($member->fresh()->isSuspended());
    }

    public function test_only_an_admin_can_suspend_or_restore_staff(): void
    {
        config(['community.membership' => 'account']);
        $manager = $this->actAsMemberManager();
        $admin = User::factory()->create()->assignRole(Role::Admin);
        $treasurer = User::factory()->create()->assignRole(Role::Treasurer);
        $suspended = User::factory()->suspended()->create()->assignRole(Role::CommunityManager);

        $page = Livewire::test(ListMembers::class);

        foreach ([$manager, $admin, $treasurer] as $staff) {
            $page->assertActionHidden(TestAction::make('suspend')->table($staff));
        }

        $page->set('activeTab', 'suspended')->assertActionHidden(TestAction::make('restore')->table($suspended));

        $this->assertTrue($admin->canSuspend($manager));
        $this->assertTrue($admin->canSuspend($suspended));
    }

    public function test_an_admin_chooses_which_managers_may_manage_members(): void
    {
        $this->actingAs(User::factory()->create()->assignRole(Role::Admin));
        Filament::setCurrentPanel('admin');
        $manager = User::factory()->create()->assignRole(Role::CommunityManager);
        $permission = PermissionModel::findByName(Permission::ManageMembers->value);

        Livewire::test(EditUser::class, ['record' => $manager->getKey()])
            ->assertFormFieldVisible('permissions')
            ->fillForm(['permissions' => [$permission->getKey()]])
            ->call('save')
            ->assertHasNoFormErrors()
            ->fillForm(['roles' => [RoleModel::findByName(Role::Treasurer->value)->getKey()]])
            ->assertFormFieldHidden('permissions');

        $this->assertTrue($manager->fresh()->managesMembers());
    }

    public function test_losing_the_manager_role_takes_the_permission_away_for_good(): void
    {
        $this->actingAs(User::factory()->create()->assignRole(Role::Admin));
        Filament::setCurrentPanel('admin');
        $manager = User::factory()->create()->assignRole(Role::CommunityManager)->givePermissionTo(Permission::ManageMembers);

        Livewire::test(EditUser::class, ['record' => $manager->getKey()])
            ->fillForm(['roles' => []])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertFalse($manager->fresh()->assignRole(Role::CommunityManager)->managesMembers());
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
