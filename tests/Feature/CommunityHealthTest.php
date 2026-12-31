<?php

namespace Tests\Feature;

use App\Enums\Feature;
use App\Enums\ReactionKind;
use App\Enums\Role;
use App\Filament\Community\Widgets\NeedsAttention;
use App\Models\Conversation;
use App\Models\Event;
use App\Models\HelpSlot;
use App\Models\Location;
use App\Models\Post;
use App\Models\PrivateConversation;
use App\Models\Registration;
use App\Models\User;
use App\States\Registration\Attended;
use App\Support\CommunityHealth;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Spatie\Permission\Models\Role as RoleModel;
use Tests\TestCase;

class CommunityHealthTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();

        config(['community.membership' => 'account']);
        Notification::fake();
        array_map(fn (Feature $feature) => $feature->switch(true), [Feature::Conversations, Feature::Posts, Feature::Messages, Feature::Reactions, Feature::HelpWanted]);
        Feature::HoldFirstPosts->switch(false);
        RoleModel::findOrCreate(Role::CommunityManager->value);
        $this->manager = $this->member('Rowan')->assignRole(Role::CommunityManager);
    }

    public function test_questions_and_new_members_stay_until_somebody_answers(): void
    {
        $asker = $this->member('Asker');
        $open = Post::factory()->question()->for($asker, 'author')->create(['title' => 'Still open', 'created_at' => now()->subDays(3)]);
        Conversation::about($open)->post($asker, 'Anyone?');
        $answered = Post::factory()->question()->for($asker, 'author')->create(['title' => 'Answered', 'created_at' => now()->subDays(3)]);
        Conversation::about($answered)->post($this->manager, 'Clamps');

        $alone = $this->member('Alone', daysAgo: 5);
        $written = $this->member('Written to', daysAgo: 5);
        PrivateConversation::start($this->manager, $written, 'Welcome!');
        $wrote = $this->member('Wrote first', daysAgo: 5);
        PrivateConversation::start($wrote, $this->manager, 'Hello?');
        $this->member('Just now', daysAgo: 0);

        $this->assertSame(['Still open'], $this->titles('Questions without a reply'));
        $this->assertSame([$alone->name, $wrote->name], $this->titles('New members nobody greeted'));

        PrivateConversation::start($this->manager, $wrote, 'Hello!');
        $this->assertSame([$alone->name], $this->titles('New members nobody greeted'));

        // Words nobody can read any more do not count.
        Conversation::about($answered)->comments()->sole()->hide($this->manager);
        Conversation::about(PrivateConversation::start($this->member('Rude'), $alone, 'Go away'))->comments()->sole()->hide($this->manager);
        $spammer = $this->member('Spammer');
        PrivateConversation::start($spammer, $alone, 'Buy this');
        Conversation::about($open)->post($spammer, 'Buy this');
        $spammer->forceFill(['suspended_at' => now()])->save();
        $this->assertSame(['Still open', 'Answered'], $this->titles('Questions without a reply'));
        $this->assertSame([$alone->name], $this->titles('New members nobody greeted'));
    }

    public function test_events_that_need_people(): void
    {
        $quiet = Event::factory()->create(['title' => 'Quiet', 'starts_at' => now()->addDays(5), 'capacity' => 20]);
        $busy = Event::factory()->create(['title' => 'Busy', 'starts_at' => now()->addDays(5), 'capacity' => 4]);
        Event::factory()->create(['title' => 'Far away', 'starts_at' => now()->addMonths(2)]);
        Registration::factory()->count(4)->for($quiet)->create();
        Registration::factory()->count(3)->for($busy)->create();
        HelpSlot::factory()->for($busy)->create(['title' => 'Taken'])->assign($this->manager);
        HelpSlot::factory()->for($busy)->create(['title' => 'Bring a jig']);

        $this->assertSame(['Quiet'], $this->titles('Events with few sign-ups'));
        $this->assertSame(['Bring a jig'], $this->titles('Jobs nobody took on'));
    }

    public function test_regulars_who_stopped_coming_are_missed(): void
    {
        [$quiet, $writes, $booked, $new] = array_map($this->member(...), ['Quiet', 'Writes', 'Booked', 'New']);

        foreach ([200, 170, 140] as $days) {
            $this->travelTo(now()->subDays($days), function () use ($quiet, $writes, $booked): void {
                $event = Event::factory()->create(['starts_at' => now()]);
                Registration::factory()->for($event)->for($quiet)->create(['state' => Attended::class]);
                Registration::factory()->for($event)->for($writes)->create(['state' => Attended::class]);
                Registration::factory()->for($event)->for($booked)->create(['state' => Attended::class]);
            });
        }

        $ahead = Event::factory()->create(['starts_at' => now()->addMonth()]);
        $calledOff = Event::factory()->create(['starts_at' => now()->addMonth(), 'cancelled_at' => now()]);
        Registration::factory()->for($ahead)->for($booked)->create(['created_at' => now()->subDays(100)]);
        Registration::factory()->for($calledOff)->for($quiet)->create(['created_at' => now()->subDays(100)]);

        $post = Post::factory()->for($writes, 'author')->create();
        // Nobody marked who came lately, so there is nothing to conclude.
        $this->assertSame([], $this->titles('Regulars who have gone quiet'));

        Registration::factory()->for(Event::factory()->state(['starts_at' => now()->subWeek()]))->for($new)->create(['state' => Attended::class]);
        $this->assertSame([$quiet->name], $this->titles('Regulars who have gone quiet'));

        // Thanks in a private message stay private.
        $post->react($new, ReactionKind::Helpful);
        Conversation::about(PrivateConversation::start($quiet, $new, 'Hi'))->comments()->sole()->react($new, ReactionKind::Helpful);
        $this->assertSame([$writes->name], $this->titles('Say thank you'));
        $this->assertSame([$quiet->name], $this->titles('Regulars who have gone quiet'));
    }

    public function test_only_community_managers_see_it(): void
    {
        Livewire::actingAs($this->manager)->test(NeedsAttention::class)->assertOk()->assertSee('What needs you');
        $this->assertTrue(NeedsAttention::canView());

        $locationManager = $this->member('Location manager');
        Location::factory()->create()->managers()->attach($locationManager);
        $this->actingAs($locationManager);
        $this->assertFalse(NeedsAttention::canView());
    }

    private function member(string $name, int $daysAgo = 365): User
    {
        return User::factory()->create(['name' => $name, 'directory_visible' => true, 'email_verified_at' => now()->subDays($daysAgo)]);
    }

    /** @return array<int, string> */
    private function titles(string $section): array
    {
        $rows = (new CommunityHealth)->sections()[$section]['rows'] ?? collect();

        return $rows->pluck('title')->all();
    }
}
