<?php

namespace Tests\Feature;

use App\Enums\Feature;
use App\Enums\Role;
use App\Enums\TaxonomySubject;
use App\Filament\Member\Pages\Messages;
use App\Filament\Member\Pages\Welcome as WelcomePage;
use App\Models\Event;
use App\Models\Post;
use App\Models\Registration;
use App\Models\Taxonomy;
use App\Models\User;
use App\Notifications\FirstEventNudge;
use App\Notifications\MemberToWelcome;
use App\States\Registration\Waitlisted;
use App\Support\Welcome;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Spatie\Permission\Models\Role as RoleModel;
use Tests\TestCase;

class WelcomeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['community.membership' => 'account']);
        array_map(fn (Feature $feature) => $feature->switch(true), [Feature::Welcome, Feature::Conversations, Feature::Posts, Feature::Messages]);
        RoleModel::findOrCreate(Role::CommunityManager->value);
        Notification::fake();
        Filament::setCurrentPanel('member');
        $this->travelTo(now()->setTime(10, 0));
    }

    public function test_the_first_steps_are_saved_as_a_new_member_goes_along(): void
    {
        $skills = Taxonomy::factory()->create(['applies_to' => TaxonomySubject::Members]);
        $turning = $skills->termNamed('Turning');
        $event = Event::factory()->create();
        $member = User::factory()->create(['directory_visible' => false]);

        $this->actingAs($member)->get('/member')->assertRedirect(WelcomePage::getUrl());
        $page = Livewire::test(WelcomePage::class)
            ->goToNextWizardStep()->assertHasFormErrors(['directory_visible'])
            ->fillForm(['directory_visible' => 'yes', "taxonomy_{$skills->slug}" => [$turning->id]])
            ->goToNextWizardStep()->assertHasNoFormErrors();

        $this->assertTrue($member->fresh()->directory_visible);
        $this->assertSame([$turning->id], $member->fresh()->terms->modelKeys());
        $this->get('/member')->assertOk();

        $page->fillForm(['hello' => 'I turn bowls.'])->goToWizardStep(3)->goToWizardStep(3)->assertSee($event->title);
        $this->assertTrue(Post::query()->sole()->isWaitingForReview());
        $page->call('finish')->assertRedirect();
    }

    public function test_only_new_members_are_sent_there_and_they_can_skip_it(): void
    {
        $this->actingAs(User::factory()->create(['email_verified_at' => now()->subMonths(2)]))->get('/member')->assertOk();

        $this->actingAs(User::factory()->create())->get('/member')->assertRedirect();
        Livewire::test(WelcomePage::class)->callAction('skip');
        $this->get('/member')->assertOk();
    }

    public function test_greeters_take_turns_and_can_write_to_someone_who_is_not_listed(): void
    {
        $manager = User::factory()->create()->assignRole(Role::CommunityManager);
        [$one, $two] = User::factory(2)->create();
        Welcome::chooseGreeters([$one->id, $two->id]);

        foreach (range(1, 3) as $minute) {
            $this->travel(1)->minutes();
            $joined = User::factory()->unverified()->create(['directory_visible' => false]);
            $joined->markEmailAsVerified();
            $greeters[] = $joined->fresh()->greeter_id;
        }

        $this->assertSame([$one->id, $two->id, $one->id], $greeters);
        Notification::assertNotSentTo($manager, MemberToWelcome::class);
        Livewire::withQueryParams(['to' => $joined->id])->actingAs($one)->test(Messages::class)->set('body', 'Hello!')->call('send')->assertHasNoErrors();
        $this->actingAs($two)->get(Messages::getUrl(['to' => $joined->id], panel: 'member'))->assertNotFound();
    }

    public function test_someone_who_did_nothing_hears_from_us_once(): void
    {
        $event = Event::factory()->create(['starts_at' => now()->addMonth()]);
        [$quiet, $active] = User::factory(2)->create();
        $event->register($active);

        $this->travel(3)->days();
        $this->artisan('members:nudge');
        Notification::assertNotSentTo($quiet, FirstEventNudge::class);

        $this->travel(5)->days();
        $this->artisan('members:nudge');
        $this->artisan('members:nudge');
        Notification::assertSentToTimes($quiet, FirstEventNudge::class, 1);
        Notification::assertNotSentTo($active, FirstEventNudge::class);
        $this->assertStringContainsString($event->title, (string) (new FirstEventNudge)->toMail($quiet)->render());

        // The one free seat goes to somebody waiting, but not when they are suspended.
        $event->update(['capacity' => 2]);
        $waiting = Registration::factory()->for($event)->create(['state' => Waitlisted::class]);
        $this->assertFalse(Event::query()->suggestedToNewcomers($quiet)->exists());
        $waiting->user->suspend();
        $this->assertTrue(Event::query()->suggestedToNewcomers($quiet)->exists());
    }
}
