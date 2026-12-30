<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Filament\Admin\Resources\Users\Pages\EditUser;
use App\Filament\Admin\Resources\Users\Pages\ListUsers;
use App\Models\Credential;
use App\Models\Event;
use App\Models\Membership;
use App\Models\User;
use App\Notifications\MovedUpFromWaitlist;
use App\Notifications\RegistrationConfirmed;
use App\States\Registration\Confirmed;
use App\States\Registration\Waitlisted;
use Filament\Actions\Testing\TestAction;
use Filament\Auth\Pages\Login;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Livewire\Livewire;
use Spatie\Permission\Models\Role as RoleModel;
use Tests\TestCase;

class SuspensionTest extends TestCase
{
    use RefreshDatabase;

    private function createRoles(): void
    {
        foreach (Role::cases() as $role) {
            RoleModel::findOrCreate($role->value);
        }
    }

    private function actingAsAdmin(): User
    {
        $this->createRoles();
        Filament::setCurrentPanel('admin');
        $admin = User::factory()->create()->assignRole(Role::Admin);
        $this->actingAs($admin);

        return $admin;
    }

    public function test_an_admin_can_suspend_and_restore_without_losing_history(): void
    {
        $this->actingAsAdmin();
        $user = User::factory()->create();
        Membership::factory()->for($user)->create();
        Credential::factory()->for($user)->create();
        Event::factory()->create()->register($user);

        Livewire::test(ListUsers::class)
            ->callAction(TestAction::make('suspend')->table($user))
            ->assertNotified('Member suspended');

        $this->assertTrue($user->fresh()->isSuspended());
        $this->assertSame([1, 1, 1], [$user->memberships()->count(), $user->credentials()->count(), $user->registrations()->count()]);

        Livewire::test(EditUser::class, ['record' => $user->id])
            ->assertActionHidden('suspend')
            ->callAction('restore')
            ->assertNotified('Member restored');

        $this->assertFalse($user->fresh()->isSuspended());
    }

    public function test_an_admin_cannot_suspend_themselves(): void
    {
        $admin = $this->actingAsAdmin();

        Livewire::test(EditUser::class, ['record' => $admin->id])->assertActionHidden('suspend');
    }

    public function test_a_suspended_user_cannot_sign_in(): void
    {
        $user = User::factory()->suspended()->create();
        $credentials = ['email' => $user->email, 'password' => 'password'];

        Livewire::test(Login::class)->fillForm($credentials)->call('authenticate')->assertHasFormErrors(['email']);
        $this->assertGuest();

        $user->reinstate();

        Livewire::test(Login::class)->fillForm($credentials)->call('authenticate')->assertHasNoFormErrors();
        $this->assertAuthenticatedAs($user);
    }

    public function test_suspending_ends_open_sessions_and_blocks_every_panel(): void
    {
        config(['session.driver' => 'database']);
        $this->createRoles();
        $user = User::factory()->create()->assignRole(Role::Admin);
        $other = User::factory()->create();

        foreach ([$user, $other] as $owner) {
            DB::table('sessions')->insert(['id' => "session-{$owner->id}", 'user_id' => $owner->id, 'payload' => '', 'last_activity' => time()]);
        }

        $rememberToken = $user->remember_token;
        $user->suspend();

        $this->assertSame([$other->id], DB::table('sessions')->pluck('user_id')->all());
        $this->assertNotSame($rememberToken, $user->fresh()->remember_token);

        Membership::factory()->for($user)->create();
        $this->assertFalse($user->isMember());

        foreach (Filament::getPanels() as $panel) {
            $this->assertFalse($user->canAccessPanel($panel));
        }
    }

    public function test_suspending_cancels_an_unused_invitation(): void
    {
        $this->actingAsAdmin();
        $user = User::factory()->unverified()->create();
        $broker = Password::broker(User::INVITATION_BROKER);
        $token = $broker->createToken($user);

        Livewire::test(ListUsers::class)->assertActionVisible(TestAction::make('sendInvitation')->table($user));

        $user->suspend();

        $this->assertFalse($broker->tokenExists($user, $token));
        Livewire::test(ListUsers::class)->assertActionHidden(TestAction::make('sendInvitation')->table($user));
    }

    public function test_a_session_that_outlives_suspension_ends_on_the_next_request(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get('/')->assertOk();
        $this->assertAuthenticatedAs($user);

        $user->suspend();

        $this->get('/')->assertOk();
        $this->assertGuest();

        // Panels have their own middleware: straight to sign-in, not a dead-end 403.
        $this->actingAs($user)->get('/member')->assertRedirect('/member/login');
        $this->assertGuest();
    }

    public function test_a_suspended_user_cannot_register_for_events(): void
    {
        $this->assertStringContainsString('suspended', Event::factory()->create()->ineligibilityReason(User::factory()->suspended()->create()));
    }

    public function test_a_suspended_person_with_a_seat_gets_no_event_email_until_restored(): void
    {
        $event = Event::factory()->create(['starts_at' => now()->addDays(3)]);
        $registration = $event->register($user = User::factory()->create());
        $user->suspend();
        $this->travel(60)->hours();

        $sent = fn (): int => Mail::mailer()->getSymfonyTransport()->messages()->count();
        $before = $sent();

        // Queued before the suspension, or by the hourly run: both are dropped when they would send.
        $user->notify(new RegistrationConfirmed($registration->fresh()));
        $this->artisan('events:send-reminders')->assertSuccessful();
        $this->assertSame($before, $sent());

        $user->reinstate();
        $this->artisan('events:send-reminders')->assertSuccessful();
        $this->assertSame($before + 1, $sent());
    }

    public function test_a_freed_seat_skips_suspended_people_on_the_waitlist(): void
    {
        $event = Event::factory()->withCapacity(1)->create();
        $seat = $event->register(User::factory()->create());
        $suspended = $event->register($user = User::factory()->create());
        $this->travel(1)->minute();
        $next = $event->register(User::factory()->create());
        $user->suspend();
        Notification::fake();

        $seat->cancel();

        Notification::assertNotSentTo($user, MovedUpFromWaitlist::class);
        Notification::assertSentTo($next->user, MovedUpFromWaitlist::class);
        $this->assertTrue($suspended->fresh()->state->equals(Waitlisted::class));
        $this->assertTrue($next->fresh()->state->equals(Confirmed::class));
    }
}
