<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Filament\Admin\Resources\Users\Pages\CreateUser;
use App\Filament\Admin\Resources\Users\Pages\EditUser;
use App\Filament\Admin\Resources\Users\Pages\ListUsers;
use App\Filament\Member\Auth\AcceptInvitation;
use App\Models\User;
use App\Notifications\UserInvitation;
use Database\Seeders\DatabaseSeeder;
use Filament\Facades\Filament;
use Illuminate\Contracts\Notifications\Dispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

class InvitationTest extends TestCase
{
    use RefreshDatabase;

    private function actAsAdmin(): User
    {
        $this->seed(DatabaseSeeder::class);
        $admin = User::factory()->create()->assignRole(Role::Admin);
        $this->actingAs($admin);
        Filament::setCurrentPanel('admin');

        return $admin;
    }

    /** Send an invitation and return the link in the email. */
    private function invite(User $user): string
    {
        Notification::fake();
        $this->assertSame(Password::RESET_LINK_SENT, $user->sendInvitation());

        $url = '';
        Notification::assertSentTo($user, function (UserInvitation $notification) use (&$url): bool {
            $url = $notification->url;

            return true;
        });

        return $url;
    }

    /** @return array{email: string, token: string} */
    private function parameters(string $url): array
    {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        return ['email' => $query['email'], 'token' => $query['token']];
    }

    public function test_creating_a_user_emails_an_invitation(): void
    {
        $this->actAsAdmin();
        Notification::fake();

        Livewire::test(CreateUser::class)
            ->assertFormFieldHidden('password')
            ->fillForm(['name' => 'Nick', 'email' => 'nick@example.com'])
            ->call('create')
            ->assertHasNoFormErrors()
            ->assertNotified('Invitation sent to nick@example.com');

        $nick = User::where('email', 'nick@example.com')->sole();
        $this->assertFalse($nick->hasVerifiedEmail());
        Notification::assertSentTo($nick, function (UserInvitation $notification) use ($nick): bool {
            $mail = $notification->toMail($nick);

            return $mail->greeting === 'Hi Nick,' && $mail->actionUrl === $notification->url && $notification->expiresInDays === 7;
        });
    }

    public function test_a_mail_failure_keeps_the_account_and_tells_the_admin(): void
    {
        $this->actAsAdmin();
        $mailIsDown = true;
        $this->mock(Dispatcher::class)->shouldReceive('send')->twice()->andReturnUsing(function () use (&$mailIsDown): void {
            throw_if($mailIsDown, new RuntimeException('Mail is down'));
        });

        Livewire::test(CreateUser::class)
            ->fillForm(['name' => 'Nick', 'email' => 'nick@example.com'])
            ->call('create')
            ->assertNotified('The invitation could not be sent');

        $nick = User::where('email', 'nick@example.com')->sole();

        // Mail works again: resending at once must not be throttled.
        $mailIsDown = false;
        Livewire::test(ListUsers::class)
            ->callTableAction('sendInvitation', $nick)
            ->assertNotified('Invitation sent to nick@example.com');
    }

    public function test_accepting_sets_the_password_verifies_the_email_and_signs_in(): void
    {
        $user = User::factory()->unverified()->create();
        $url = $this->invite($user);
        Filament::setCurrentPanel('member');

        $this->get($url)->assertOk()->assertSee('Save and sign in');

        Livewire::test(AcceptInvitation::class, $this->parameters($url))
            ->fillForm(['password' => 'a-good-password', 'passwordConfirmation' => 'a-good-password'])
            ->call('resetPassword')
            ->assertHasNoFormErrors()
            ->assertRedirect('/member');

        $user->refresh();
        $this->assertTrue($user->hasVerifiedEmail());
        $this->assertTrue(Hash::check('a-good-password', $user->password));
        $this->assertAuthenticatedAs($user);
        $this->get('/member')->assertOk();
    }

    public function test_a_link_works_once_and_for_a_week(): void
    {
        $user = User::factory()->unverified()->create();
        $url = $this->invite($user);

        $this->travel(6)->days();
        $this->get($url)->assertOk();

        $this->travel(2)->days();
        $this->get($url)->assertRedirect('/member/login');

        $url = $this->invite($user);
        Password::broker(User::INVITATION_BROKER)->deleteToken($user);
        $this->get($url)->assertRedirect('/member/login');
    }

    public function test_an_altered_link_is_refused(): void
    {
        $url = $this->invite(User::factory()->unverified()->create());

        $this->get(str_replace('email=', 'email=x', $url))->assertForbidden();
    }

    public function test_only_unconfirmed_users_can_be_sent_another_invitation(): void
    {
        $this->actAsAdmin();
        Notification::fake();
        $pending = User::factory()->unverified()->create();
        $confirmed = User::factory()->create();

        Livewire::test(ListUsers::class)
            ->assertTableActionHidden('sendInvitation', $confirmed)
            ->callTableAction('sendInvitation', $pending)
            ->assertNotified("Invitation sent to {$pending->email}");

        Notification::assertSentTo($pending, UserInvitation::class);
    }

    public function test_an_admin_can_mark_an_email_verified(): void
    {
        $this->actAsAdmin();
        $user = User::factory()->unverified()->create();

        Livewire::test(EditUser::class, ['record' => $user->getKey()])
            ->fillForm(['email_verified_at' => now()->toDateTimeString()])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertTrue($user->refresh()->hasVerifiedEmail());
    }

    public function test_a_seeded_admin_without_a_password_is_invited_once(): void
    {
        Notification::fake();
        config(['community.admin.email' => 'tim@example.com', 'community.admin.password' => null]);

        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class);

        Notification::assertSentToTimes(User::where('email', 'tim@example.com')->sole(), UserInvitation::class, 1);
    }
}
