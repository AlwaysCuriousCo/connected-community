<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Filament\Community\Widgets\CommunityActivity;
use App\Models\Announcement;
use App\Models\Event;
use App\Models\LibraryItem;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Storyfeed\Facades\Storyfeed;
use Tests\TestCase;

class StoryFeedTest extends TestCase
{
    use RefreshDatabase;

    public function test_registrations_name_who_acted_and_who_moved_off_the_waitlist(): void
    {
        [$morgan, $sam, $lee] = [$this->person('Morgan'), $this->person('Sam'), $this->person('Lee')];
        $staff = $this->person('Casey');
        $class = Storyfeed::withoutRecording(fn (): Event => Event::factory()->withCapacity(1)->create(['title' => 'Turning Class']));

        $this->actingAs($morgan);
        $seat = $class->register($morgan);
        $class->register($morgan);
        $this->actingAs($sam);
        $class->register($sam);
        $this->actingAs($staff);
        $class->register($lee);
        $this->actingAs($morgan);
        $seat->cancel();

        $this->assertHeadlines([
            'Morgan registered for Turning Class',
            'Sam joined the waitlist for Turning Class',
            'Casey added Lee to the waitlist for Turning Class',
            'Morgan cancelled a registration for Turning Class',
            'Sam moved off the waitlist for Turning Class',
        ]);
    }

    public function test_content_is_news_once_it_leaves_draft(): void
    {
        $this->actingAs($this->person('Casey'));

        $event = Event::factory()->draft()->create(['title' => 'Open Shop']);
        $this->assertHeadlines([]);

        $event->update(['published_at' => now()]);
        $event->update(['title' => 'Open Shop Night', 'published_at' => now()->subHour()]);
        Announcement::factory()->create(['title' => 'January News', 'published_at' => now()->addDay()]);

        $this->assertHeadlines([
            'Casey published Open Shop Night',
            'Casey scheduled January News to be published',
        ]);
    }

    public function test_resources_and_new_members_are_reported(): void
    {
        $member = User::factory()->unverified()->create(['name' => 'Morgan']);
        $member->markEmailAsVerified();

        $this->actingAs($member);
        $notes = LibraryItem::factory()->pending()->create(['title' => 'Finishing Notes', 'submitted_by' => $member->id]);
        $this->actingAs($this->person('Casey'));
        $notes->approve();

        $this->assertHeadlines([
            'Morgan joined the community',
            'Morgan shared Finishing Notes for review',
            'Casey added Finishing Notes to the library',
        ]);
    }

    public function test_the_community_dashboard_shows_the_feed_to_staff(): void
    {
        $this->seed(DatabaseSeeder::class);
        $staff = $this->person('Casey')->assignRole(Role::CommunityManager);
        $event = Event::factory()->create(['title' => 'Turning Class']);
        $morgan = $this->person('Morgan');
        $event->register($morgan);

        $this->actingAs($this->person('Sam'))->get('/community')->assertForbidden();
        $this->assertFalse(CommunityActivity::canView());

        $this->actingAs($staff)->get('/community')->assertOk()->assertSeeLivewire(CommunityActivity::class);
        Livewire::test(CommunityActivity::class)
            ->assertSee(['Morgan', 'registered for', 'Turning Class'])
            ->assertSee(route('filament.community.resources.events.edit', ['record' => $event]))
            ->assertSee(route('filament.community.resources.members.view', ['record' => $morgan]))
            ->assertDontSee('Show more');
    }

    public function test_older_stories_open_on_request(): void
    {
        $this->seed(DatabaseSeeder::class);
        $staff = $this->person('Casey')->assignRole(Role::CommunityManager);

        foreach (range(1, 16) as $number) {
            $this->travel(1)->minutes();
            $member = User::factory()->unverified()->create(['name' => "Member {$number}."]);
            $member->markEmailAsVerified();
        }

        Livewire::actingAs($staff)->test(CommunityActivity::class)
            ->assertSee(['Member 16.', 'Show more'])
            ->assertDontSee('Member 1.')
            ->call('showMore')
            ->assertSee('Member 1.')
            ->assertDontSee('Show more');
    }

    public function test_backfilling_tells_past_stories_once_and_when_they_happened(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->travelTo(now()->startOfSecond()->subDays(10));

        $class = Storyfeed::withoutRecording(function (): Event {
            [$morgan, $sam] = [$this->person('Morgan'), $this->person('Sam')];
            $staff = User::factory()->unverified()->create()->assignRole(Role::CommunityManager);

            $this->travel(1)->hours();
            $class = Event::factory()->withCapacity(1)->create(['title' => 'Turning Class', 'published_at' => now()->subYear()]);
            Event::factory()->draft()->create();
            Announcement::factory()->create(['title' => 'January News', 'author_id' => $morgan->id, 'published_at' => now()->addMonth()]);

            $this->travel(1)->hours();
            $seat = $class->register($morgan);
            $this->travel(1)->hours();
            $class->register($sam);
            $notes = LibraryItem::factory()->pending()->create(['title' => 'Finishing Notes', 'submitted_by' => $sam->id]);

            $this->travel(1)->hours();
            $notes->approve();
            LibraryItem::factory()->create(['submitted_by' => $staff->id])->unpublish();
            $this->travel(1)->hours();
            $seat->cancel();

            return $class;
        });

        // Recorded live before the backfill ran, so it is not told again.
        $this->travel(1)->days();
        $lee = $this->person('Lee');
        $this->actingAs($lee);
        $this->travel(1)->minutes();
        $class->register($lee);
        auth()->logout();
        $this->travelBack();

        $this->artisan('community:backfill-activity')->expectsOutput('Added 9 past stories.')->assertSuccessful();
        $this->artisan('community:backfill-activity')->expectsOutput('Added 0 past stories.')->assertSuccessful();

        $this->assertHeadlines([
            'Morgan joined the community',
            'Sam joined the community',
            'Turning Class was published',
            'Morgan scheduled January News to be published',
            'Sam registered for Turning Class',
            'Sam shared Finishing Notes for review',
            'Finishing Notes was added to the library',
            'Morgan cancelled a registration for Turning Class',
            'Lee joined the community',
            'Lee joined the waitlist for Turning Class',
        ]);
    }

    private function person(string $name): User
    {
        return User::factory()->create(['name' => $name]);
    }

    /**
     * @param  list<string>  $expected  oldest first
     */
    private function assertHeadlines(array $expected): void
    {
        $this->assertSame($expected, Storyfeed::feed()->log()->get()
            ->map(fn ($story): string => (string) $story->headline())->reverse()->values()->all());
    }
}
