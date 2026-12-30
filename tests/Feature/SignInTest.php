<?php

namespace Tests\Feature;

use App\Livewire\EventRegistration;
use App\Models\Announcement;
use App\Models\Event;
use App\Models\User;
use App\Notifications\NewsPublished;
use App\Notifications\SignInLink;
use Filament\Auth\Pages\Login;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class SignInTest extends TestCase
{
    use RefreshDatabase;

    public function test_signing_in_from_an_event_returns_there_and_registers(): void
    {
        $event = Event::factory()->create();
        $user = User::factory()->create();

        Livewire::test(EventRegistration::class, ['event' => $event])->call('signIn')->assertRedirect(route('filament.member.auth.login'));

        Filament::setCurrentPanel('member');
        Livewire::test(Login::class)
            ->fillForm(['email' => $user->email, 'password' => 'password'])
            ->call('authenticate')
            ->assertRedirect(route('events.show', $event));

        $this->get(route('events.show', $event))->assertSee("You're registered.");
        $this->assertSame(1, $event->registrations()->whereBelongsTo($user)->count());

        // Only the visit that was interrupted registers anyone.
        $event->registrations()->sole()->cancel();
        $this->get(route('events.show', $event))->assertDontSee("You're registered.");
    }

    public function test_sign_in_only_returns_to_pages_on_this_site(): void
    {
        $this->get(route('sign-in', ['next' => '/news?page=2']));
        $this->assertSame(url('/news?page=2'), session('url.intended'));

        session()->forget('url.intended');

        foreach (['https://evil.example', '//evil.example', '/\\evil.example', "/\t/evil.example"] as $next) {
            $this->get(route('sign-in', ['next' => $next]))->assertRedirect(route('filament.member.auth.login'));
            $this->assertNull(session('url.intended'));
        }
    }

    public function test_members_only_links_in_emails_lead_through_sign_in(): void
    {
        $news = Announcement::factory()->create(['is_public' => false]);
        $url = (new NewsPublished($news))->toMail($member = User::factory()->create())->actionUrl;

        $this->get($url)->assertRedirect(route('filament.member.auth.login'));
        $this->assertSame(route('news.show', $news), session('url.intended'));
        $this->actingAs($member)->get($url)->assertRedirect(route('news.show', $news));
    }

    public function test_an_emailed_link_signs_in_once_and_ends_a_strangers_password(): void
    {
        Notification::fake();
        $user = User::factory()->unverified()->create(['email' => 'Casey@example.com']);

        $this->post(route('sign-in.link'), ['email' => 'casey@example.com'])->assertSessionHas('sent');
        $url = Notification::sent($user, SignInLink::class)->sole()->url;

        $this->get($url)->assertOk();
        $this->assertGuest();

        $this->post($url)->assertRedirect(route('filament.member.pages.dashboard'));
        $this->assertAuthenticatedAs($user);
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
        $this->assertFalse(Hash::check('password', $user->fresh()->password));

        auth()->logout();
        $this->post($url);
        $this->assertGuest();
    }

    public function test_proving_the_address_signs_out_a_stranger_who_signed_up_with_it(): void
    {
        $user = User::factory()->unverified()->create();
        auth()->login($user);
        $this->get(route('home'))->assertOk();
        $this->assertAuthenticated();

        // The owner proves the address in another browser; the stranger's session loads the account afresh.
        $user->fresh()->confirmEmailOwnership();
        auth()->forgetUser();

        $this->get(route('home'));
        $this->assertGuest();
    }

    public function test_the_link_form_gives_nothing_away_and_refuses_suspended_accounts(): void
    {
        Notification::fake();
        $suspended = User::factory()->suspended()->create();

        foreach (['nobody@example.com', $suspended->email] as $email) {
            $this->post(route('sign-in.link'), ['email' => $email])->assertSessionHas('sent', $email);
        }

        Notification::assertNothingSent();
    }

    public function test_google_opens_the_matching_account_or_creates_one(): void
    {
        $user = User::factory()->create(['email' => 'casey@example.com']);

        $this->googleReturns(['sub' => 'g-1', 'email' => 'Casey@example.com', 'email_verified' => true, 'name' => 'Casey']);
        $this->assertAuthenticatedAs($user);
        auth()->logout();

        // Linked by id from now on, whatever the address becomes.
        $user->update(['email' => 'new@example.com']);
        $this->googleReturns(['sub' => 'g-1', 'email' => 'casey@example.com', 'email_verified' => true, 'name' => 'Casey']);
        $this->assertAuthenticatedAs($user);
        auth()->logout();

        $this->googleReturns(['sub' => 'g-2', 'email' => 'robin@example.com', 'email_verified' => true, 'name' => 'Robin']);
        $this->assertSame('Robin', auth()->user()->name);
        $this->assertTrue(auth()->user()->hasVerifiedEmail());
    }

    public function test_google_is_refused_without_a_verified_address_a_matching_state_or_good_standing(): void
    {
        User::factory()->create(['email' => 'casey@example.com']);
        User::factory()->suspended()->create(['email' => 'out@example.com']);

        $this->googleReturns(['sub' => 'g-1', 'email' => 'casey@example.com', 'email_verified' => false]);
        $this->assertGuest();

        $this->googleReturns(['sub' => 'g-2', 'email' => 'out@example.com', 'email_verified' => true]);
        $this->assertGuest();

        $this->googleReturns(['sub' => 'g-1', 'email' => 'casey@example.com', 'email_verified' => true], state: 'forged');
        $this->assertGuest();
    }

    /**
     * @param  array<string, mixed>  $profile
     */
    private function googleReturns(array $profile, ?string $state = null): void
    {
        config(['services.google' => ['client_id' => 'id', 'client_secret' => 'secret']]);
        Http::swap(new Factory);
        Http::fake(['oauth2.googleapis.com/*' => ['access_token' => 'token'], 'openidconnect.googleapis.com/*' => $profile]);

        $this->get(route('sign-in.google'))->assertRedirectContains('accounts.google.com');
        $this->get(route('sign-in.google.callback', ['code' => 'code', 'state' => $state ?? session('google_state')]))->assertRedirect();
    }
}
