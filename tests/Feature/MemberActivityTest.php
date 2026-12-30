<?php

namespace Tests\Feature;

use App\Enums\Feature;
use App\Enums\Role;
use App\Filament\Member\Resources\Directory\DirectoryResource;
use App\Filament\Member\Widgets\MemberActivity;
use App\Models\Announcement;
use App\Models\Event;
use App\Models\LibraryItem;
use App\Models\User;
use App\Support\MemberFeed;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class MemberActivityTest extends TestCase
{
    use RefreshDatabase;

    private User $viewer;

    private User $staff;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
        config(['community.membership' => 'account']);
        Feature::ActivityFeed->switch(true);

        $this->viewer = $this->person('Vic', false);
        $this->staff = $this->person('Casey', false)->assignRole(Role::CommunityManager);
    }

    public function test_it_tells_what_is_open_to_the_member_and_nothing_else(): void
    {
        $this->actingAs($this->staff);
        $class = Event::factory()->create(['title' => 'Turning Class']);
        Announcement::factory()->create(['title' => 'January News', 'is_public' => false]);
        $private = Announcement::factory()->create(['title' => 'Board Only', 'is_public' => false]);
        $private->setLists(['user:'.$this->staff->id], []);
        LibraryItem::factory()->create(['title' => 'Finishing Notes', 'is_public' => false]);

        Event::factory()->create(['title' => 'Later Class', 'published_at' => now()->addWeek()]);
        LibraryItem::factory()->pending()->create(['title' => 'Pending Notes', 'submitted_by' => $this->person('Pat')->id]);
        $class->register($this->person('Rae'));

        $this->assertHeadlines([
            'An organizer published Turning Class',
            'An organizer published January News',
            'An organizer added Finishing Notes to the library',
        ]);

        $class->update(['published_at' => null]);
        $this->assertHeadlines([
            'An organizer published January News',
            'An organizer added Finishing Notes to the library',
        ]);
    }

    public function test_people_are_named_only_while_they_are_in_the_directory(): void
    {
        $listed = $this->join('Morgan', true);
        $this->join('Hidden Harper', false);
        $this->assertHeadlines(['Morgan joined the community']);

        $listed->update(['directory_visible' => false]);
        $this->assertHeadlines([]);

        $listed->update(['directory_visible' => true]);
        Feature::Directory->switch(false);
        $this->assertHeadlines([]);
    }

    public function test_who_is_going_follows_the_event_page(): void
    {
        [$class, $membersOnly, $full] = [
            Event::factory()->create(['title' => 'Turning Class']),
            Event::factory()->create(['title' => 'Members Night', 'members_only' => true]),
            Event::factory()->withCapacity(1)->create(['title' => 'Full Class']),
        ];
        $morgan = $this->person('Morgan');
        $this->actingAs($morgan);
        $seat = $class->register($morgan);
        $membersOnly->register($morgan);
        $harper = $this->person('Harper', false);
        $this->actingAs($harper);
        $full->register($harper);
        $this->actingAs($morgan);
        $full->register($morgan);

        $published = ['Turning Class was published', 'Members Night was published', 'Full Class was published'];
        $this->assertHeadlines($published);

        Feature::Attendees->switch(true);
        $this->assertHeadlines([...$published, 'Morgan registered for Turning Class', 'Morgan registered for Members Night']);

        // Leaving and coming back is one story, not two.
        $this->travel(1)->minutes();
        $membersOnly->registrations()->sole()->cancel();
        $membersOnly->register($morgan);
        $this->assertHeadlines([...$published, 'Morgan registered for Turning Class', 'Morgan registered for Members Night']);

        $seat->cancel();
        $this->assertHeadlines([...$published, 'Morgan registered for Members Night']);

        // Without a current membership they are neither named nor told who is.
        config(['community.membership' => 'paid']);
        $this->assertHeadlines($published);
    }

    public function test_scheduled_content_is_news_once_it_goes_live(): void
    {
        $this->actingAs($this->staff);
        Announcement::factory()->create(['title' => 'January News', 'published_at' => now()->addDay()]);

        $this->artisan('community:announce-scheduled')->assertSuccessful();
        $this->assertHeadlines([]);

        $this->travel(2)->days();
        $this->artisan('community:announce-scheduled')->assertSuccessful();
        $this->artisan('community:announce-scheduled')->assertSuccessful();
        $this->assertHeadlines(['January News was published']);
    }

    public function test_the_dashboard_links_within_the_member_area_and_never_names_hidden_people(): void
    {
        $this->actingAs($this->staff);
        $class = Event::factory()->create(['title' => 'Turning Class']);
        $this->join('Morgan', true);

        $this->actingAs($this->viewer)->get('/member')->assertOk()->assertSeeLivewire(MemberActivity::class);
        Livewire::test(MemberActivity::class)
            ->assertSee(['An organizer', 'Turning Class', 'Morgan', 'joined the community'])
            ->assertSeeHtml(e(route('events.show', $class)))
            ->assertSeeHtml(e(DirectoryResource::getUrl(parameters: ['search' => 'Morgan'], panel: 'member')))
            ->assertDontSeeHtml('Casey')
            ->assertDontSeeHtml('/community/');

        Feature::ActivityFeed->switch(false);
        $this->get('/member')->assertOk()->assertDontSeeLivewire(MemberActivity::class);
    }

    public function test_listed_organizers_are_named_only_to_people_who_may_look_them_up(): void
    {
        $this->staff->update(['directory_visible' => true]);
        $this->actingAs($this->staff);
        Event::factory()->create(['title' => 'Turning Class']);

        $this->actingAs($this->viewer);
        Livewire::test(MemberActivity::class)->assertSee(['Casey', 'Turning Class']);

        config(['community.membership' => 'paid']);
        Livewire::test(MemberActivity::class)
            ->assertSee(['An organizer', 'Turning Class'])
            ->assertDontSeeHtml('Casey')
            ->assertDontSeeHtml('/member/directory');
    }

    private function person(string $name, bool $listed = true): User
    {
        return User::factory()->create(['name' => $name, 'directory_visible' => $listed]);
    }

    private function join(string $name, bool $listed): User
    {
        $member = User::factory()->unverified()->create(['name' => $name, 'directory_visible' => $listed]);
        $member->markEmailAsVerified();

        return $member;
    }

    /**
     * @param  list<string>  $expected
     */
    private function assertHeadlines(array $expected): void
    {
        $previousUser = auth()->user();
        $viewer = $this->viewer->fresh();
        $this->actingAs($viewer);

        $headlines = MemberFeed::visibleTo($viewer)->log()->get()
            ->map(fn ($story): string => (string) $story->headline())->all();

        $previousUser ? $this->actingAs($previousUser) : auth()->forgetUser();

        $this->assertEqualsCanonicalizing($expected, $headlines);
    }
}
