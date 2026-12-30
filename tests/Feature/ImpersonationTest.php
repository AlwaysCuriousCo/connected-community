<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Filament\Admin\Resources\Users\Pages\EditUser;
use App\Filament\Admin\Resources\Users\Pages\ListUsers;
use App\Models\User;
use App\Support\Impersonation;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Livewire\Livewire;
use Spatie\Permission\Models\Role as RoleModel;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class ImpersonationTest extends TestCase
{
    use RefreshDatabase;

    private const BAR = 'Return to my account';

    private User $admin;

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (Role::cases() as $role) {
            RoleModel::findOrCreate($role->value);
        }

        $this->admin = User::factory()->create()->assignRole(Role::Admin);
        $this->member = User::factory()->create();
    }

    /** Through real requests, so the panel's own session checks run too. */
    private function impersonate(): void
    {
        $this->actingAs($this->admin)->get('/admin')->assertOk()->assertDontSee(self::BAR);
        Impersonation::start($this->member);
    }

    public function test_an_admin_can_use_the_site_as_a_member_and_return(): void
    {
        Filament::setCurrentPanel('admin');
        $this->actingAs($this->admin);

        Livewire::test(ListUsers::class)
            ->callAction(TestAction::make('impersonate')->table($this->member))
            ->assertRedirect('/member');

        $this->assertAuthenticatedAs($this->member);
        $this->get('/member')->assertOk()->assertSee(self::BAR);
        $this->get('/')->assertOk()->assertSee(self::BAR);
        $this->get('/admin')->assertForbidden();

        $this->post('/impersonation/stop')->assertRedirect("/admin/users/{$this->member->id}/edit");
        $this->assertAuthenticatedAs($this->admin);
        $this->get('/admin')->assertOk()->assertDontSee(self::BAR);
    }

    public function test_signing_out_returns_to_the_admin_and_keeps_the_members_own_logins(): void
    {
        $token = $this->member->remember_token;
        $this->impersonate();

        $this->post('/member/logout')->assertRedirect("/admin/users/{$this->member->id}/edit");

        $this->assertAuthenticatedAs($this->admin);
        $this->assertSame($token, $this->member->fresh()->remember_token);
    }

    public function test_admins_suspended_people_and_yourself_cannot_be_impersonated(): void
    {
        Filament::setCurrentPanel('admin');
        $this->actingAs($this->admin);
        $otherAdmin = User::factory()->create()->assignRole(Role::Admin);

        foreach ([$this->admin, $otherAdmin, User::factory()->suspended()->create()] as $user) {
            Livewire::test(EditUser::class, ['record' => $user->id])->assertActionHidden('impersonate');
        }
    }

    public function test_only_an_admin_can_impersonate(): void
    {
        $this->actingAs(User::factory()->create()->assignRole(Role::CommunityManager));

        $this->expectException(HttpException::class);
        Impersonation::start($this->member);
    }

    public function test_an_admin_who_is_suspended_or_demoted_loses_the_borrowed_session(): void
    {
        $this->impersonate();
        $this->admin->suspend();

        $this->get('/member')->assertRedirect('/member/login');
        $this->assertGuest();

        $this->admin->reinstate();
        $this->impersonate();
        $this->admin->removeRole(Role::Admin);

        $this->get('/')->assertRedirect('/member/login');
        $this->assertGuest();
    }

    public function test_accepting_an_invitation_does_not_switch_to_impersonating_someone_else(): void
    {
        $this->impersonate();
        Auth::login(User::factory()->create()); // what AcceptInvitation does

        $this->get('/member')->assertRedirect("/admin/users/{$this->member->id}/edit");
        $this->assertAuthenticatedAs($this->admin);
    }

    public function test_the_admin_gets_their_session_back_when_the_member_becomes_an_admin(): void
    {
        $this->impersonate();
        $this->member->assignRole(Role::Admin);

        $this->get('/member')->assertRedirect("/admin/users/{$this->member->id}/edit");
        $this->assertAuthenticatedAs($this->admin);
    }
}
