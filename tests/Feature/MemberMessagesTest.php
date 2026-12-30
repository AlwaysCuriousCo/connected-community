<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Filament\Community\Resources\Announcements\Pages\CreateAnnouncement;
use App\Filament\Community\Resources\Announcements\Pages\EditAnnouncement;
use App\Models\Announcement;
use App\Models\Membership;
use App\Models\MembershipPlan;
use App\Models\User;
use App\Notifications\NewsPublished;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Spatie\Permission\Models\Role as RoleModel;
use Tests\TestCase;

class MemberMessagesTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (Role::cases() as $role) {
            RoleModel::findOrCreate($role->value);
        }

        $this->manager = User::factory()->create()->assignRole(Role::CommunityManager);
        Filament::setCurrentPanel('community');
    }

    /** Emails and the site must agree on who a message is for. */
    public function test_a_private_message_reaches_and_shows_to_its_lists_only(): void
    {
        $gold = MembershipPlan::factory()->create();
        $onPlan = User::factory()->has(Membership::factory()->for($gold, 'plan'))->create();
        $lapsed = User::factory()->has(Membership::factory()->for($gold, 'plan')->state(['expires_at' => now()->subMonth()]))->create();
        $picked = User::factory()->create();
        $other = User::factory()->create();

        $cases = [
            [[], [], [$this->manager, $onPlan, $lapsed, $picked, $other]],
            [["plan:{$gold->id}"], [], [$onPlan]],
            [['role:community_manager', "user:{$picked->id}"], [], [$this->manager, $picked]],
            [[], ['role:community_manager', "plan:{$gold->id}"], [$lapsed, $picked, $other]],
            [["plan:{$gold->id}", "user:{$picked->id}"], ["user:{$picked->id}"], [$onPlan]],
            [["plan:{$gold->id}"], ["plan:{$gold->id}"], []],
        ];

        foreach ($cases as [$to, $hidden, $expected]) {
            Notification::fake();
            $message = Announcement::factory()->create(['is_public' => false, 'email_members' => true]);
            $message->setLists($to, $hidden);

            $this->artisan('news:send-emails');

            foreach (User::all() as $user) {
                $isFor = collect($expected)->contains->is($user);
                $isFor ? Notification::assertSentTo($user, NewsPublished::class) : Notification::assertNotSentTo($user, NewsPublished::class);
                $this->actingAs($user->fresh())->get(route('news.show', $message))->assertStatus($isFor ? 200 : 404);
            }

            auth()->logout();
            $this->get(route('news.show', $message))->assertNotFound();
            $message->delete();
        }
    }

    public function test_saving_an_older_message_keeps_a_level_that_is_no_longer_offered(): void
    {
        config(['community.membership' => 'paid']);
        $plan = MembershipPlan::factory()->create(['is_active' => true]);
        $message = Announcement::factory()->create(['is_public' => false]);
        $message->setLists(["plan:{$plan->id}"], []);
        $plan->update(['is_active' => false]);

        Livewire::actingAs($this->manager)->test(EditAnnouncement::class, ['record' => $message->getRouteKey()])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(["plan:{$plan->id}"], $message->lists()->pluck('list')->all());
    }

    public function test_a_community_manager_sends_a_message_to_chosen_lists(): void
    {
        $picked = User::factory()->create();
        $skipped = User::factory()->create();

        $form = Livewire::withQueryParams(['message' => 1])->actingAs($this->manager)
            ->test(CreateAnnouncement::class)
            ->assertSchemaStateSet(['is_public' => false, 'email_members' => true])
            ->assertSee('Goes to 3 people')
            ->fillForm(['title' => 'Set-up crew', 'slug' => 'set-up-crew', 'body' => '<p>Doors at 5.</p>', 'everyone' => 0])
            ->call('create')
            ->assertHasFormErrors(['to_people'])
            ->fillForm(['to_lists' => ['role:community_manager'], 'to_people' => [$picked->id], 'hidden_people' => [$skipped->id]])
            ->assertSee('Goes to 2 people')
            ->call('create')
            ->assertHasNoFormErrors();

        $message = Announcement::sole();
        $this->assertEqualsCanonicalizing([$this->manager->id, $picked->id], $message->audience()->pluck('id')->all());

        // Saving again keeps the lists, and going public clears them.
        $edit = Livewire::actingAs($this->manager)->test(EditAnnouncement::class, ['record' => $message->getRouteKey()])->call('save')->assertHasNoFormErrors();
        $this->assertSame(3, $message->lists()->count());

        $edit->fillForm(['is_public' => 1])->call('save')->assertHasNoFormErrors();
        $this->assertSame(0, $message->lists()->count());
    }
}
