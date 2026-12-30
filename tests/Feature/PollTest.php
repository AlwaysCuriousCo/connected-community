<?php

namespace Tests\Feature;

use App\Enums\Feature;
use App\Enums\Role;
use App\Filament\Community\Resources\Announcements\Pages\CreateAnnouncement;
use App\Filament\Community\Resources\Announcements\Pages\EditAnnouncement;
use App\Livewire\PollBox;
use App\Livewire\PostEditor;
use App\Models\Announcement;
use App\Models\Event;
use App\Models\Post;
use App\Models\User;
use App\Notifications\NewsPublished;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role as RoleModel;
use Tests\TestCase;

class PollTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['community.membership' => 'account']);
        array_map(fn (Feature $feature) => $feature->switch(true), [Feature::Polls, Feature::Conversations, Feature::Posts]);
        Feature::HoldFirstPosts->switch(false);
        RoleModel::findOrCreate(Role::CommunityManager->value);
    }

    public function test_a_manager_asks_and_members_answer_from_the_email(): void
    {
        $manager = User::factory()->create()->assignRole(Role::CommunityManager);
        Filament::setCurrentPanel('community');
        Livewire::actingAs($manager)->test(CreateAnnouncement::class)
            ->fillForm(['title' => 'Shop tour', 'slug' => 'shop-tour', 'type' => 'news', 'is_public' => true, 'published_at' => now()->subMinute(), 'poll_question' => 'Which Saturday?'])
            ->fillForm(['poll_answers' => "The 9th\nThe 16th"])
            ->call('create')->assertHasNoFormErrors();

        $news = Announcement::query()->sole();
        [$first, $second] = $news->poll->answers->all();
        $member = User::factory()->create(['name' => 'Sam Ortega']);
        $this->assertStringContainsString(urlencode("answer={$second->id}"), (string) (new NewsPublished($news))->toMail($member)->render());

        // Opening the link fills it in, and does not vote by itself.
        Livewire::withQueryParams(['answer' => $second->id])->actingAs($member)->test(PollBox::class, ['subject' => $news])
            ->assertSet('pick', $second->id)->assertDontSee('1 person answered');
        $this->assertFalse($news->poll->hasVotes());

        Livewire::test(PollBox::class, ['subject' => $news])->set('pick', $second->id)->call('vote')->assertSee('1 person answered')
            ->call('change')->set('pick', $first->id)->call('vote');
        $this->assertSame([$first->id], $news->poll->picksOf($member));

        // Votes stay on the answers that stay.
        Livewire::actingAs($manager)->test(EditAnnouncement::class, ['record' => $news->getRouteKey()])
            ->fillForm(['poll_answers' => "The 23rd\nThe 9th"])->call('save')->assertHasNoFormErrors();
        $this->assertSame(['The 23rd' => 0, 'The 9th' => 1], $news->poll->answers()->withCount('voters')->pluck('voters_count', 'label')->all());
    }

    public function test_names_stay_out_of_anonymous_polls_and_messages_to_a_few(): void
    {
        [$voter, $reader] = User::factory(2)->create();
        $anonymous = Event::factory()->create();
        $anonymous->setPoll('Snacks?', "Yes\nNo", isAnonymous: true);
        $message = Announcement::factory()->create(['is_public' => false, 'published_at' => now()->subHour()]);
        $message->setLists(["user:{$voter->id}", "user:{$reader->id}"], []);
        $message->setPoll('Can you drive?', "Yes\nNo");

        foreach ([$anonymous, $message->fresh()] as $subject) {
            $answer = $subject->poll->answers->first()->id;
            $subject->poll->vote($voter, [$answer]);
            Livewire::actingAs($reader)->test(PollBox::class, ['subject' => $subject])->set('pick', $answer)->call('vote')->assertSee('2 people answered')->assertDontSee($voter->name);
        }

        $anonymous->setPoll('Snacks?', "Yes\nNo", isAnonymous: false);
        $this->assertTrue($anonymous->poll->is_anonymous);

        Livewire::actingAs(User::factory()->create())->test(PollBox::class, ['subject' => $message->fresh()])->assertDontSee('people answered')->set('pick', 1)->call('vote')->assertForbidden();
    }

    public function test_one_answer_unless_several_are_allowed_and_none_after_it_closed(): void
    {
        $member = User::factory()->create();
        $post = Post::factory()->create();
        $post->setPoll('Which?', "A\nB\nC", isMultiple: true);
        $ids = $post->poll->answers->modelKeys();
        $post->poll->vote($member, [$ids[0], $ids[1], 999]);
        $this->assertSame([$ids[0], $ids[1]], $post->poll->picksOf($member));

        $post->setPoll('Which?', "A\nB\nC");
        $this->assertSame([$ids[0]], $post->poll->picksOf($member));
        // A page from before the answers changed does not cost them their vote.
        Livewire::actingAs($member)->test(PollBox::class, ['subject' => $post->fresh()])->set('pick', 999)->call('vote')->assertHasErrors('pick');
        $this->assertSame([$ids[0]], $post->poll->picksOf($member));
        $post->poll->vote($member, $ids);
        $this->assertCount(1, $post->poll->picksOf($member));

        $post->poll->update(['closes_at' => now()->subMinute()]);
        Livewire::actingAs(User::factory()->create())->test(PollBox::class, ['subject' => $post->fresh()])->set('pick', $ids[2])->call('vote')->assertHasErrors('pick');
    }

    public function test_a_member_adds_a_poll_to_a_post(): void
    {
        Livewire::actingAs(User::factory()->create())->test(PostEditor::class)
            ->set(['title' => 'Tour', 'body' => 'Help me pick', 'pollQuestion' => 'When?', 'pollAnswers' => 'Only one'])
            ->call('save')->assertHasErrors('pollAnswers')
            ->set('pollAnswers', "Morning\nEvening")->call('save')->assertHasNoErrors();

        $post = Post::query()->sole();
        $this->get($post->url())->assertOk()->assertSee(['When?', 'Evening']);
        $post->delete();
        $this->assertDatabaseCount('poll_answers', 0);
    }
}
